<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM library: packages, learners and tracking.

namespace local_enrollocus\scorm;

defined('MOODLE_INTERNAL') || die();

/**
 * All reads and writes behind the SCORM pages.
 *
 * Learners enrolled here are not Moodle users. Each gets a random token, and
 * holding that token (their personal link) is what grants access.
 */
class manager {

    /** How long an unconfirmed learner keeps a limited place, in seconds. */
    private const HOLD_TIME = 86400;

    /** File area holding the unzipped packages; itemid is the package id. */
    const FILEAREA = 'scormcontent';

    /**
     * Unzip and register a package.
     *
     * @param \stored_file $zip
     * @param string $name Display name; empty to use the title in the manifest.
     * @return int Package id.
     * @throws \moodle_exception When the zip is not a usable SCORM package.
     */
    public static function create_package(\stored_file $zip, string $name = ''): int {
        global $DB, $USER;

        $packer = get_file_packer('application/zip');
        $files = $zip->list_files($packer);
        if (!$files) {
            throw new \moodle_exception('scorm_error_badzip', 'local_enrollocus');
        }

        // The manifest belongs at the root, but zipping the enclosing folder is
        // a common mistake, so accept the shallowest one.
        $manifestpath = null;
        foreach ($files as $file) {
            if (strtolower(basename($file->pathname)) === 'imsmanifest.xml'
                    && ($manifestpath === null
                        || substr_count($file->pathname, '/') < substr_count($manifestpath, '/'))) {
                $manifestpath = $file->pathname;
            }
        }
        if ($manifestpath === null) {
            throw new \moodle_exception('scorm_error_nomanifest', 'local_enrollocus');
        }
        $root = dirname($manifestpath) === '.' ? '' : dirname($manifestpath) . '/';

        $now = time();
        $contextid = \context_system::instance()->id;
        $packageid = $DB->insert_record('local_enrollocus_scorm', (object) [
            'name'         => $name,
            'scormversion' => '',
            'createdby'    => $USER->id,
            'timecreated'  => $now,
            'timemodified' => $now,
        ]);

        try {
            if (!$zip->extract_to_storage($packer, $contextid, 'local_enrollocus', self::FILEAREA, $packageid, '/')) {
                throw new \moodle_exception('scorm_error_badzip', 'local_enrollocus');
            }
            $manifestfile = get_file_storage()->get_file($contextid, 'local_enrollocus', self::FILEAREA,
                $packageid, '/' . $root, basename($manifestpath));
            if (!$manifestfile) {
                throw new \moodle_exception('scorm_error_nomanifest', 'local_enrollocus');
            }
            $manifest = new manifest($manifestfile->get_content());

            foreach ($manifest->scos as $i => $sco) {
                if (!preg_match('~^https?://~i', $sco->launch)) {
                    $sco->launch = $root . $sco->launch;
                }
                $sco->packageid = $packageid;
                $sco->sortorder = $i;
                $DB->insert_record('local_enrollocus_scorm_sco', $sco);
            }

            if ($name === '') {
                $name = $manifest->title !== '' ? $manifest->title : $zip->get_filename();
            }
            $DB->update_record('local_enrollocus_scorm', (object) [
                'id'           => $packageid,
                'name'         => \core_text::substr($name, 0, 255),
                'scormversion' => $manifest->version,
            ]);
        } catch (\Throwable $e) {
            self::delete_package($packageid);
            throw $e;
        }
        return $packageid;
    }

    /**
     * Delete a package with its files, learners and results.
     *
     * @param int $packageid
     */
    public static function delete_package(int $packageid): void {
        global $DB;

        $DB->delete_records_select('local_enrollocus_scorm_trk',
            'learnerid IN (SELECT id FROM {local_enrollocus_scorm_user} WHERE packageid = ?)', [$packageid]);
        $DB->delete_records('local_enrollocus_scorm_user', ['packageid' => $packageid]);
        $DB->delete_records('local_enrollocus_scorm_sco', ['packageid' => $packageid]);
        $DB->delete_records('local_enrollocus_scorm', ['id' => $packageid]);
        get_file_storage()->delete_area_files(\context_system::instance()->id,
            'local_enrollocus', self::FILEAREA, $packageid);
    }

    /**
     * Split pasted text into learners: one per line, "Name, email" or just an email.
     *
     * @param string $text
     * @return array [learners as ['name' =>, 'email' =>], lines that could not be read]
     */
    public static function parse_learners(string $text): array {
        $learners = [];
        $invalid = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // Comma, semicolon or tab, so a paste from a spreadsheet works too.
            $parts = array_values(array_filter(array_map('trim', preg_split('/[,;\t]/', $line)), 'strlen'));
            $email = $parts ? \core_text::strtolower(array_pop($parts)) : '';
            if (!validate_email($email) || \core_text::strlen($email) > 100) {
                $invalid[] = $line;
                continue;
            }
            if (isset($learners[$email])) {
                continue; // Listed twice: keep the first.
            }
            $name = clean_param(implode(' ', $parts), PARAM_TEXT);
            $learners[$email] = [
                'name'  => \core_text::substr($name !== '' ? $name : $email, 0, 255),
                'email' => $email,
            ];
        }
        return [array_values($learners), $invalid];
    }

    /**
     * Enrol learners, skipping any already on the package.
     *
     * @param int $packageid
     * @param array $learners From parse_learners().
     * @param bool $sendemail Queue an email with each new learner's link.
     * @return int Number newly enrolled.
     */
    public static function enrol(int $packageid, array $learners, bool $sendemail): int {
        global $DB;

        $added = 0;
        foreach ($learners as $learner) {
            $existing = $DB->get_record('local_enrollocus_scorm_user',
                ['packageid' => $packageid, 'email' => $learner['email']]);
            if ($existing && !$existing->heldtill) {
                continue;
            }
            if ($existing) {
                // Signed up by the open link but never confirmed: the manager vouches for them.
                $id = $existing->id;
                $DB->update_record('local_enrollocus_scorm_user', (object) [
                    'id' => $id, 'name' => $learner['name'], 'selfenrolled' => 0, 'heldtill' => 0,
                ]);
            } else {
                $id = self::add_learner($packageid, $learner['name'], $learner['email'], false);
            }
            if ($sendemail) {
                self::queue_invite($id);
            }
            $added++;
        }
        return $added;
    }

    /**
     * @param int $packageid
     * @param string $name
     * @param string $email Lower case.
     * @param bool $selfenrolled Joined by the open link.
     * @param int $heldtill Until when to keep the place of an unconfirmed address, 0 if there is nothing to confirm.
     * @return int Learner id.
     */
    private static function add_learner(int $packageid, string $name, string $email, bool $selfenrolled,
            int $heldtill = 0): int {
        global $DB;
        return $DB->insert_record('local_enrollocus_scorm_user', (object) [
            'packageid'    => $packageid,
            'name'         => $name,
            'email'        => $email,
            'token'        => bin2hex(random_bytes(20)),
            'active'       => 1,
            'selfenrolled' => $selfenrolled ? 1 : 0,
            'heldtill'     => $heldtill,
            'status'       => 'notstarted',
            'totaltime'    => 0,
            'timecreated'  => time(),
        ]);
    }

    /**
     * Change a package's open share link.
     *
     * @param int $packageid
     * @param bool $active
     * @param int $expiry Last moment to join, 0 for never.
     * @param int $limit Most learners who can join by it, 0 for no limit.
     * @param bool $verify Send the personal link by email instead of opening the course.
     */
    public static function save_open_link(int $packageid, bool $active, int $expiry = 0, int $limit = 0,
            bool $verify = false): void {
        global $DB;
        $DB->update_record('local_enrollocus_scorm', (object) [
            'id'           => $packageid,
            'openactive'   => $active ? 1 : 0,
            'openexpiry'   => max(0, $expiry),
            'openlimit'    => max(0, $limit),
            'openverify'   => $verify ? 1 : 0,
            'timemodified' => time(),
        ]);
        if ($active && !$DB->get_field('local_enrollocus_scorm', 'opentoken', ['id' => $packageid])) {
            self::renew_open_link($packageid);
        }
    }

    /**
     * Give the open share link a new address, so the old one stops working.
     *
     * @param int $packageid
     */
    public static function renew_open_link(int $packageid): void {
        global $DB;
        $DB->set_field('local_enrollocus_scorm', 'opentoken', bin2hex(random_bytes(20)), ['id' => $packageid]);
    }

    /**
     * Why nobody new can join by the open link right now, or null if they can.
     *
     * @param \stdClass $package
     * @return string|null 'off', 'expired' or 'full'
     */
    public static function open_link_closed(\stdClass $package): ?string {
        global $DB;
        if (!$package->openactive || !$package->opentoken) {
            return 'off';
        }
        if ($package->openexpiry && $package->openexpiry < time()) {
            return 'expired';
        }
        return self::is_full($package) ? 'full' : null;
    }

    /**
     * Whether the open link's places are taken. Unconfirmed learners whose
     * place is no longer held do not count.
     *
     * @param \stdClass $package
     * @return bool
     */
    private static function is_full(\stdClass $package): bool {
        global $DB;
        return $package->openlimit && $DB->count_records_select('local_enrollocus_scorm_user',
            'packageid = ? AND selfenrolled = 1 AND (heldtill = 0 OR heldtill >= ?)',
            [$package->id, time()]) >= $package->openlimit;
    }

    /**
     * Someone opened a personal link: that confirms the email address it was
     * sent to, and makes a held place theirs for good.
     *
     * @param string $token
     * @return bool False if the place was no longer held and the rest are taken.
     */
    public static function confirm_place(string $token): bool {
        global $DB;

        $find = ['token' => $token, 'active' => 1];
        $learner = $token !== '' ? $DB->get_record('local_enrollocus_scorm_user', $find) : null;
        if (!$learner || !$learner->heldtill) {
            return true;
        }
        $package = $DB->get_record('local_enrollocus_scorm', ['id' => $learner->packageid], '*', MUST_EXIST);
        $lock = \core\lock\lock_config::get_lock_factory('local_enrollocus_scorm')->get_lock('join' . $package->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if ($learner->heldtill < time() && self::is_full($package)) {
                // Unless they were confirmed while this waited for the lock.
                return !$DB->get_field('local_enrollocus_scorm_user', 'heldtill', ['id' => $learner->id]);
            }
            $DB->set_field('local_enrollocus_scorm_user', 'heldtill', 0, ['id' => $learner->id]);
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Someone filled in the open link's form.
     *
     * An email address that is already enrolled never opens that learner's
     * course: anyone could type it. Its owner is emailed the link instead.
     *
     * @param \stdClass $package
     * @param string $name
     * @param string $email
     * @return array [outcome, learner|null]; the outcome is 'joined', 'emailed',
     *               'exists', 'badname', 'bademail' or one of open_link_closed()
     */
    public static function join(\stdClass $package, string $name, string $email): array {
        global $DB;

        $name = trim(clean_param($name, PARAM_TEXT));
        $email = \core_text::strtolower(trim($email));
        // The name goes into the invitation email, so it must not carry a link.
        if ($name === '' || \core_text::strlen($name) > 100 || preg_match('~//|www\.|[\r\n]~i', $name)) {
            return ['badname', null];
        }
        if (!validate_email($email) || \core_text::strlen($email) > 100) {
            return ['bademail', null];
        }

        // One at a time per package, so the limit holds and nobody is added twice.
        $lock = \core\lock\lock_config::get_lock_factory('local_enrollocus_scorm')->get_lock('join' . $package->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $existing = $DB->get_record('local_enrollocus_scorm_user', ['packageid' => $package->id, 'email' => $email]);
            if ($existing) {
                // Not more than one email every ten minutes, whoever is asking.
                if ($existing->active && (int) $existing->timeinvited < time() - 600) {
                    self::queue_invite($existing->id);
                }
                return ['exists', null];
            }
            $closed = self::open_link_closed($package);
            if ($closed !== null) {
                return [$closed, null];
            }
            $id = self::add_learner($package->id, $name, $email, true,
                $package->openverify ? time() + self::HOLD_TIME : 0);
        } finally {
            $lock->release();
        }

        if ($package->openverify) {
            self::queue_invite($id);
            return ['emailed', null];
        }
        return ['joined', $DB->get_record('local_enrollocus_scorm_user', ['id' => $id], '*', MUST_EXIST)];
    }

    /**
     * Email a learner their link on the next cron run.
     *
     * @param int $learnerid
     */
    public static function queue_invite(int $learnerid): void {
        $task = new \local_enrollocus\task\send_scorm_invite();
        $task->set_custom_data(['learnerid' => $learnerid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Result totals per package.
     *
     * Completion rate: learners who completed or passed, out of all enrolled.
     * Pass rate: learners who passed, out of those who passed or failed.
     * Average score and time only count learners who have one.
     * A rate or average with nothing to count is null.
     *
     * @param int $packageid One package, or 0 for all.
     * @return \stdClass[] Keyed by package id; packages without learners are included.
     */
    public static function get_summaries(int $packageid = 0): array {
        global $DB;

        $count = function(string $status): string {
            return "SUM(CASE WHEN l.status = '$status' THEN 1 ELSE 0 END) AS $status";
        };
        $rows = $DB->get_records_sql(
            "SELECT p.id, COUNT(l.id) AS enrolled,
                    {$count('notstarted')}, {$count('incomplete')}, {$count('completed')},
                    {$count('passed')}, {$count('failed')},
                    AVG(l.score) AS avgscore,
                    AVG(CASE WHEN l.totaltime > 0 THEN l.totaltime ELSE NULL END) AS avgtime
               FROM {local_enrollocus_scorm} p
          LEFT JOIN {local_enrollocus_scorm_user} l ON l.packageid = p.id" .
            ($packageid ? ' WHERE p.id = :id' : '') . '
           GROUP BY p.id',
            $packageid ? ['id' => $packageid] : []
        );
        foreach ($rows as $row) {
            foreach (['enrolled', 'notstarted', 'incomplete', 'completed', 'passed', 'failed'] as $key) {
                $row->$key = (int) $row->$key;
            }
            $graded = $row->passed + $row->failed;
            $row->completionrate = $row->enrolled ? ($row->completed + $row->passed) / $row->enrolled * 100 : null;
            $row->passrate = $graded ? $row->passed / $graded * 100 : null;
            $row->avgscore = $row->avgscore === null ? null : (float) $row->avgscore;
            $row->avgtime = $row->avgtime === null ? null : (int) round($row->avgtime);
        }
        return $rows;
    }

    /**
     * A percentage for display, or "-" when there is none.
     *
     * @param float|null $value
     * @return string
     */
    public static function format_percent(?float $value): string {
        return $value === null ? '-' : format_float($value, 0) . '%';
    }

    /**
     * Remove a learner and their results.
     *
     * @param int $learnerid
     */
    public static function remove_learner(int $learnerid): void {
        global $DB;
        $DB->delete_records('local_enrollocus_scorm_trk', ['learnerid' => $learnerid]);
        $DB->delete_records('local_enrollocus_scorm_user', ['id' => $learnerid]);
    }

    /**
     * Everything held about one learner, by email address, for them to read.
     * Personal links are left out: they are credentials, not information.
     *
     * @param string $email Lower case.
     * @return array[] One entry per course.
     */
    public static function get_personal_data(string $email): array {
        global $DB;

        $date = function($time) {
            return $time ? userdate($time, '%Y-%m-%d %H:%M', 99, false) : null;
        };
        $number = function($value) {
            return $value === null ? null : (float) $value;
        };
        $learners = $DB->get_records_sql(
            'SELECT l.*, p.name AS course
               FROM {local_enrollocus_scorm_user} l
               JOIN {local_enrollocus_scorm} p ON p.id = l.packageid
              WHERE l.email = ?
           ORDER BY l.id', [$email]);
        $courses = [];
        foreach ($learners as $learner) {
            $tracks = $DB->get_records_sql(
                'SELECT t.*, s.title
                   FROM {local_enrollocus_scorm_trk} t
                   JOIN {local_enrollocus_scorm_sco} s ON s.id = t.scoid
                  WHERE t.learnerid = ?
               ORDER BY s.sortorder, s.id', [$learner->id]);
            $items = [];
            foreach ($tracks as $track) {
                $items[] = [
                    'title'            => $track->title,
                    'completion'       => $track->completion,
                    'success'          => $track->success,
                    'score'            => $number($track->score),
                    'timespentseconds' => (int) $track->totaltime,
                    'started'          => $date($track->timecreated),
                    'lastsaved'        => $date($track->timemodified),
                    // What the course itself recorded, such as answers and position.
                    'savedstate'       => json_decode((string) $track->cmidata, true),
                ];
            }
            $courses[] = [
                'course'           => $learner->course,
                'name'             => $learner->name,
                'email'            => $learner->email,
                'joinedbylink'     => (bool) $learner->selfenrolled,
                'emailunconfirmed' => (bool) $learner->heldtill,
                'linkactive'       => (bool) $learner->active,
                'status'           => get_string('scorm_status_' . $learner->status, 'local_enrollocus'),
                'score'            => $number($learner->score),
                'timespentseconds' => (int) $learner->totaltime,
                'enrolled'         => $date($learner->timecreated),
                'invited'          => $date($learner->timeinvited),
                'started'          => $date($learner->timestarted),
                'completed'        => $date($learner->timecompleted),
                'lastaccess'       => $date($learner->lastaccess),
                'items'            => $items,
            ];
        }
        return $courses;
    }

    /**
     * Remove one learner, by email address, from every course.
     *
     * @param string $email Lower case.
     */
    public static function delete_personal_data(string $email): void {
        global $DB;
        foreach ($DB->get_fieldset_select('local_enrollocus_scorm_user', 'id', 'email = ?', [$email]) as $id) {
            self::remove_learner((int) $id);
        }
    }

    /**
     * The learner a link belongs to, or null if it is unknown or switched off.
     *
     * @param string $token
     * @return \stdClass|null
     */
    public static function get_learner_by_token(string $token): ?\stdClass {
        global $DB;
        if ($token === '') {
            return null;
        }
        return $DB->get_record('local_enrollocus_scorm_user',
            ['token' => $token, 'active' => 1, 'heldtill' => 0]) ?: null;
    }

    /**
     * A learner's personal link.
     *
     * @param \stdClass $learner
     * @return \moodle_url
     */
    public static function get_link(\stdClass $learner): \moodle_url {
        return new \moodle_url('/local/enrollocus/scorm/play.php', ['t' => $learner->token]);
    }

    /**
     * URL of a SCO's launch page.
     *
     * The access key is part of the path, so the relative links inside the
     * package carry it along.
     *
     * @param \stdClass $sco
     * @param string $access A learner token, or 'preview' for managers.
     * @return string
     */
    public static function get_launch_url(\stdClass $sco, string $access): string {
        global $CFG;
        if (preg_match('~^https?://~i', $sco->launch)) {
            return $sco->launch;
        }
        return $CFG->wwwroot . '/pluginfile.php/' . \context_system::instance()->id . '/local_enrollocus/' .
            self::FILEAREA . '/' . $access . '/' . $sco->packageid . '/' .
            str_replace(' ', '%20', ltrim($sco->launch, '/'));
    }

    /**
     * Note that a learner opened a SCO.
     *
     * @param \stdClass $learner
     * @param \stdClass $sco
     */
    public static function record_launch(\stdClass $learner, \stdClass $sco): void {
        global $DB;

        $now = time();
        if (!$DB->record_exists('local_enrollocus_scorm_trk', ['learnerid' => $learner->id, 'scoid' => $sco->id])) {
            $DB->insert_record('local_enrollocus_scorm_trk', (object) [
                'learnerid'    => $learner->id,
                'scoid'        => $sco->id,
                // Assets are plain pages that never report back: opening one completes it.
                'completion'   => $sco->scormtype === 'asset' ? 'completed' : 'incomplete',
                'success'      => 'unknown',
                'totaltime'    => 0,
                'timecreated'  => $now,
                'timemodified' => $now,
            ]);
        }
        self::update_learner($learner->id);
    }

    /**
     * Save a commit sent by the player.
     *
     * Results never go backwards: reopening a finished course to review it
     * must not turn a pass into "in progress". The best score is kept.
     *
     * @param \stdClass $learner
     * @param \stdClass $sco
     * @param array $data completionStatus, successStatus, totalTimeSeconds, score, runtimeData.
     */
    public static function save_track(\stdClass $learner, \stdClass $sco, array $data): void {
        global $DB;

        $track = $DB->get_record('local_enrollocus_scorm_trk',
            ['learnerid' => $learner->id, 'scoid' => $sco->id], '*', MUST_EXIST);

        $success = $data['successStatus'] ?? '';
        if ($success === 'passed' || ($success === 'failed' && $track->success !== 'passed')) {
            $track->success = $success;
        }
        if (($data['completionStatus'] ?? '') === 'completed') {
            $track->completion = 'completed';
        }

        $score = self::extract_score($data['score'] ?? null);
        if ($score !== null && ($track->score === null || $score > (float) $track->score)) {
            $track->score = $score;
        }

        $seconds = $data['totalTimeSeconds'] ?? null;
        if (is_numeric($seconds)) {
            $track->totaltime = max((int) $track->totaltime, min((int) $seconds, 999999999));
        }

        if (isset($data['runtimeData']) && is_array($data['runtimeData'])) {
            $track->cmidata = json_encode([
                'saveid' => clean_param($data['saveid'] ?? '', PARAM_ALPHANUM),
                'cmi'    => $data['runtimeData']['cmi'] ?? $data['runtimeData'],
            ]);
        }
        $track->timemodified = time();
        $DB->update_record('local_enrollocus_scorm_trk', $track);
        self::update_learner($learner->id);
    }

    /**
     * Score as a 0-100 percentage, or null when none was reported.
     *
     * @param mixed $score Array with scaled and/or raw, min, max.
     * @return float|null
     */
    private static function extract_score($score): ?float {
        if (!is_array($score)) {
            return null;
        }
        $num = function(string $key) use ($score): ?float {
            return isset($score[$key]) && is_numeric($score[$key]) ? (float) $score[$key] : null;
        };
        $raw = $num('raw');
        if ($num('scaled') !== null) {
            $value = $num('scaled') * 100;
        } else if ($raw !== null) {
            $min = $num('min') ?? 0.0;
            $max = $num('max') ?? 100.0;
            $value = $max > $min ? ($raw - $min) / ($max - $min) * 100 : $raw;
        } else {
            return null;
        }
        return round(max(0.0, min(100.0, $value)), 2);
    }

    /**
     * Roll a learner's SCO results up onto their enrolment row.
     *
     * @param int $learnerid
     */
    private static function update_learner(int $learnerid): void {
        global $DB;

        $learner = $DB->get_record('local_enrollocus_scorm_user', ['id' => $learnerid], '*', MUST_EXIST);
        $total = $DB->count_records('local_enrollocus_scorm_sco', ['packageid' => $learner->packageid]);
        $tracks = $DB->get_records('local_enrollocus_scorm_trk', ['learnerid' => $learnerid]);

        $finished = 0;
        $failed = false;
        $passed = false;
        $time = 0;
        $scores = [];
        foreach ($tracks as $track) {
            $failed = $failed || $track->success === 'failed';
            $passed = $passed || $track->success === 'passed';
            // Some packages report only pass or fail; either one means it was finished.
            if ($track->completion === 'completed' || $track->success !== 'unknown') {
                $finished++;
            }
            $time += (int) $track->totaltime;
            if ($track->score !== null) {
                $scores[] = (float) $track->score;
            }
        }

        $now = time();
        if ($finished < $total) {
            $learner->status = 'incomplete';
        } else if ($failed) {
            $learner->status = 'failed';
        } else {
            $learner->status = $passed ? 'passed' : 'completed';
        }
        if (in_array($learner->status, ['completed', 'passed'], true) && !$learner->timecompleted) {
            $learner->timecompleted = $now;
        }
        $learner->score = $scores ? round(array_sum($scores) / count($scores), 2) : null;
        $learner->totaltime = $time;
        $learner->timestarted = $learner->timestarted ?: $now;
        $learner->lastaccess = $now;
        $DB->update_record('local_enrollocus_scorm_user', $learner);
    }

    /**
     * Id the player gave its last save, so it can tell whether that save has arrived.
     *
     * @param \stdClass $sco
     * @param \stdClass $learner
     * @return string
     */
    public static function get_saveid(\stdClass $sco, \stdClass $learner): string {
        global $DB;
        $cmidata = $DB->get_field('local_enrollocus_scorm_trk', 'cmidata',
            ['learnerid' => $learner->id, 'scoid' => $sco->id]);
        return $cmidata ? (json_decode($cmidata, true)['saveid'] ?? '') : '';
    }

    /**
     * Saved CMI values to hand back to the content at launch.
     *
     * @param \stdClass $package
     * @param \stdClass $sco
     * @param \stdClass|null $learner Null in preview.
     * @return array
     */
    public static function get_initial_cmi(\stdClass $package, \stdClass $sco, ?\stdClass $learner): array {
        global $DB;

        $track = $learner ? $DB->get_record('local_enrollocus_scorm_trk',
            ['learnerid' => $learner->id, 'scoid' => $sco->id]) : null;
        $saved = $track && $track->cmidata ? json_decode($track->cmidata, true) : [];
        $cmi = $saved['cmi'] ?? $saved;
        $seconds = $track ? (int) $track->totaltime : 0;
        $id = $learner ? 'learner-' . $learner->id : 'preview';
        $name = $learner ? $learner->name : get_string('scorm_preview', 'local_enrollocus');

        if ($package->scormversion === '1.2') {
            $core = $cmi['core'] ?? [];
            unset($core['session_time'], $core['exit']);
            $core['student_id'] = $id;
            $core['student_name'] = $name;
            $core['total_time'] = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
            $core['entry'] = $saved ? 'resume' : 'ab-initio';
            $core['credit'] = 'credit';
            $core['lesson_mode'] = 'normal';
            $cmi['core'] = $core;
            if ($sco->masteryscore !== null) {
                $cmi['student_data'] = ['mastery_score' => (string) (float) $sco->masteryscore] + ($cmi['student_data'] ?? []);
            }
        } else {
            unset($cmi['session_time'], $cmi['exit']);
            $cmi['learner_id'] = $id;
            $cmi['learner_name'] = $name;
            $cmi['total_time'] = 'PT' . $seconds . 'S';
            $cmi['entry'] = $saved ? 'resume' : 'ab-initio';
            $cmi['credit'] = 'credit';
            $cmi['mode'] = 'normal';
            if ($sco->masteryscore !== null) {
                $cmi['scaled_passing_score'] = (string) (float) $sco->masteryscore;
            }
        }
        $cmi['launch_data'] = (string) $sco->launchdata;
        return $cmi;
    }
}
