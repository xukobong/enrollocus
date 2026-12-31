<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - real-time enrollment/completion/telemetry dashboard.

namespace local_enrollocus\task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Scheduled task (every 15 min) that rolls per-course enrolment / completion /
 * activity data into local_enrollocus_stats_daily so the dashboard reads one
 * small precomputed row per course per day instead of aggregating live.
 *
 * Responsibilities:
 *   - today's snapshot counts (enrolled, completed, DISTINCT active learners)
 *   - a per-day "new enrolments" delta to drive trend charts
 *   - a 0-100 risk score for every active enrolled learner, stored on the
 *     completion row and averaged onto the daily stats
 *   - rounds the drill-down completion table out so *every* enrolled learner
 *     has a row (not only those who fired an event)
 *   - records whether the course has completion tracking enabled so the UI
 *     can explain when the completion numbers may be flat
 */
class recompute_stats extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_recompute_stats', 'local_enrollocus');
    }

    public function execute(): void {
        global $DB;

        $now = time();
        $today = strtotime('today midnight');
        $atriskdays = (int) get_config('local_enrollocus', 'atriskdays');
        $atriskdays = $atriskdays > 0 ? $atriskdays : 14;
        $atriskcutoff = $now - ($atriskdays * DAYSECS);
        $activewindow = $now - (7 * DAYSECS);

        mtrace('local_enrollocus: recompute_stats starting');

        // Any course that has ever produced an enrolment, completion or activity row.
        $courseids = $DB->get_fieldset_sql(
            "SELECT courseid FROM {local_enrollocus_enrol}
             UNION
             SELECT courseid FROM {local_enrollocus_completion}
             UNION
             SELECT courseid FROM {local_enrollocus_activity}"
        );

        if (empty($courseids)) {
            mtrace('local_enrollocus: no courses with data to process');
            return;
        }

        $courses = $DB->get_records_list('course', 'id', $courseids);
        foreach ($courseids as $courseid) {
            if (!isset($courses[$courseid])) {
                continue; // Course was deleted; keep historical stats rows.
            }
            $this->recompute_one($DB, $courses[$courseid], $today, $now, $atriskdays, $atriskcutoff, $activewindow);
        }

        mtrace('local_enrollocus: recomputed stats for ' . count($courses) . ' course(s)');
    }

    /**
     * Recompute and persist one course's daily stats + learner risk scores.
     *
     * @param \moodle_database $DB
     * @param \stdClass $course
     * @param int $today Midnight timestamp for today.
     * @param int $now Current time.
     * @param int $atriskdays Configured at-risk window in days.
     * @param int $atriskcutoff Unix cutoff for the at-risk window.
     * @param int $activewindow Unix cutoff for "active in the last 7 days".
     */
    private function recompute_one(\moodle_database $DB, \stdClass $course, int $today, int $now, int $atriskdays, int $atriskcutoff, int $activewindow): void {
        $courseid = (int) $course->id;

        $cinfo = new \completion_info($course);
        $completionon = $cinfo->is_enabled() ? 1 : 0;
        $totalactivities = $completionon ? count($cinfo->get_activities()) : 0;

        $enrolledcount = $DB->count_records('local_enrollocus_enrol', [
            'courseid' => $courseid, 'status' => 'active',
        ]);

        $newenrolments = $DB->count_records_select(
            'local_enrollocus_enrol',
            'courseid = :cid AND status = :status AND timeenrolled >= :day',
            ['cid' => $courseid, 'status' => 'active', 'day' => $today]
        );

        $completedcount = $DB->count_records_select(
            'local_enrollocus_completion',
            'courseid = :cid AND timecompleted IS NOT NULL',
            ['cid' => $courseid]
        );

        $avgpct = (float) ($DB->get_field_sql(
            'SELECT AVG(percentcomplete) FROM {local_enrollocus_completion} WHERE courseid = :cid',
            ['cid' => $courseid]
        ) ?: 0);

        // Distinct learners active in the last 7 days (per user, not per row).
        $activelearners = (int) $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid)
               FROM {local_enrollocus_activity}
              WHERE courseid = :cid AND lastaccess >= :cut',
            ['cid' => $courseid, 'cut' => $activewindow]
        );
// Every active enrolled learner + their latest activity and completion state.
        $users = $DB->get_records_sql(
            "SELECT e.userid, e.timeenrolled,
                    c.id AS completedrowid, c.timecompleted, c.percentcomplete,
                    c.activitiestotal, c.activitiesdone,
                    a.lastaccess
               FROM {local_enrollocus_enrol} e
               LEFT JOIN {local_enrollocus_completion} c ON c.userid = e.userid AND c.courseid = e.courseid
               LEFT JOIN (
                     SELECT userid, MAX(lastaccess) AS lastaccess
                       FROM {local_enrollocus_activity} WHERE courseid = :cid
                      GROUP BY userid
               ) a ON a.userid = e.userid
              WHERE e.courseid = :cid2 AND e.status = 'active'",
            ['cid' => $courseid, 'cid2' => $courseid]
        );

        $atriskcount = 0;
        $risksum = 0.0;
        $riskcount = 0;

        foreach ($users as $u) {
            $pct = (float) ($u->percentcomplete ?? 0);
            $lastaccess = (int) ($u->lastaccess ?? 0);
            $timeenrolled = (int) $u->timeenrolled;

            $risk = \local_enrollocus\helper::risk_score($lastaccess, $timeenrolled, $pct, $atriskdays);

            // Same definition as the drill-down service: active enrolment, not
            // completed, no activity within the at-risk window (or none at all).
            if (!$u->timecompleted && ($lastaccess === 0 || $lastaccess < $atriskcutoff)) {
                $atriskcount++;
            }

            $risksum += $risk;
            $riskcount++;

            $this->sync_completion_row($DB, $u, $courseid, $pct, $risk, $completionon, $totalactivities, $now);
        }

        $avgrisk = $riskcount > 0 ? round($risksum / $riskcount, 2) : 0.0;
        $avgpct = round($avgpct, 2);

        $existing = $DB->get_record('local_enrollocus_stats_daily', [
            'courseid' => $courseid, 'statdate' => $today,
        ]);

        $record = (object) [
            'courseid'           => $courseid,
            'statdate'           => $today,
            'enrolledcount'      => $enrolledcount,
            'completedcount'     => $completedcount,
            'activelearners'     => $activelearners,
            'avgcompletionpct'   => $avgpct,
            'atriskcount'        => $atriskcount,
            'newenrolments'      => $newenrolments,
            'completiontracking' => $completionon,
            'avgriskscore'       => $avgrisk,
        ];

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_enrollocus_stats_daily', $record);
        } else {
            $DB->insert_record('local_enrollocus_stats_daily', $record);
        }
    }

    /**
     * Make sure an enrolled learner has a completion row so the drill-down
     * shows the whole roster, and keep that row's risk score current.
     *
     * @param \moodle_database $DB
     * @param \stdClass $u An enrolled user row (from the JOIN above).
     * @param int $courseid
     * @param float $pct
     * @param float $risk
     * @param int $completionon 1 when the course tracks completion.
     * @param int $totalactivities Count of tracked activities in the course.
     * @param int $now
     */
    private function sync_completion_row(\moodle_database $DB, \stdClass $u, int $courseid, float $pct, float $risk, int $completionon, int $totalactivities, int $now): void {
        if ($u->completedrowid) {
            $comp = $DB->get_record('local_enrollocus_completion', ['id' => $u->completedrowid]);
            if (!$comp) {
                return;
            }
            if ($completionon && (int) $comp->activitiestotal === 0 && $totalactivities > 0 && !$comp->timecompleted) {
                $comp->activitiestotal = $totalactivities;
            }
            $comp->riskscore = $risk;
            $comp->timemodified = $now;
            $DB->update_record('local_enrollocus_completion', $comp);
            return;
        }

        $DB->insert_record('local_enrollocus_completion', (object) [
            'userid'          => (int) $u->userid,
            'courseid'        => $courseid,
            'timecompleted'   => null,
            'percentcomplete' => $pct,
            'activitiestotal' => $completionon ? $totalactivities : 0,
            'activitiesdone'  => 0,
            'riskscore'       => $risk,
            'timemodified'    => $now,
        ]);
    }
}