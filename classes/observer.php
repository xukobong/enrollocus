<?php
namespace local_enrollocus;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Keeps local_enrollocus_* summary tables in sync as Moodle events fire.
 * Deliberately writes small, cheap rows here — heavier aggregation
 * (daily stats, at-risk flags) happens in the scheduled task, not here.
 */
class observer {

    public static function enrolment_created(\core\event\user_enrolment_created $event): void {
        global $DB;

        $data = $event->get_record_snapshot('user_enrolments', $event->objectid);
        if (!$data) {
            return; // Parallel event stream; nothing to snapshot.
        }
        $enrol = $DB->get_record('enrol', ['id' => $data->enrolid]);

        $record = new \stdClass();
        $record->userid       = $event->relateduserid;
        $record->courseid     = $event->courseid;
        $record->enrolmethod  = $enrol ? $enrol->enrol : 'unknown';
        $record->timeenrolled = $data->timestart ?: $data->timecreated;
        $record->status       = $data->status == 0 ? 'active' : 'suspended';
        $record->timemodified = time();

        $existing = $DB->get_record('local_enrollocus_enrol', [
            'userid' => $record->userid, 'courseid' => $record->courseid,
        ]);

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_enrollocus_enrol', $record);
        } else {
            $DB->insert_record('local_enrollocus_enrol', $record);
        }
    }

    public static function enrolment_updated(\core\event\user_enrolment_updated $event): void {
        global $DB;

        $data = $event->get_record_snapshot('user_enrolments', $event->objectid);

        $existing = $DB->get_record('local_enrollocus_enrol', [
            'userid' => $event->relateduserid, 'courseid' => $event->courseid,
        ]);

        if ($existing) {
            $existing->status       = $data->status == 0 ? 'active' : 'suspended';
            $existing->timemodified = time();
            $DB->update_record('local_enrollocus_enrol', $existing);
        }
    }

    public static function enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        global $DB;

        $DB->set_field('local_enrollocus_enrol', 'status', 'expired', [
            'userid' => $event->relateduserid, 'courseid' => $event->courseid,
        ]);
    }

    public static function course_completed(\core\event\course_completed $event): void {
        global $DB;

        $record = self::get_or_create_completion($event->relateduserid, $event->courseid);
        $record->timecompleted   = time();
        $record->percentcomplete = 100.00;
        $record->riskscore       = 0.00;
        $record->timemodified    = time();
        $DB->update_record('local_enrollocus_completion', $record);
    }

    public static function module_completion_updated(\core\event\course_module_completion_updated $event): void {
        global $DB;

        $courseid = $event->courseid;
        $userid   = $event->relateduserid;

        $cinfo = new \completion_info(get_course($courseid));
        if (!$cinfo->is_enabled()) {
            return;
        }

        $activities = $cinfo->get_activities();
        $total = count($activities);
        $done  = 0;

        foreach ($activities as $cm) {
            $data = $cinfo->get_data($cm, false, $userid);
            if (in_array($data->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS])) {
                $done++;
            }
        }

        $record = self::get_or_create_completion($userid, $courseid);
        $record->activitiestotal   = $total;
        $record->activitiesdone    = $done;
        $record->percentcomplete   = $total > 0 ? round(($done / $total) * 100, 2) : 0;
        $record->timemodified      = time();
        $DB->update_record('local_enrollocus_completion', $record);
    }

    public static function module_viewed(\core\event\course_module_viewed $event): void {
        global $DB;

        if (!$event->userid) {
            return; // Guest/anonymous views are noise, not telemetry.
        }

        $today = strtotime('today midnight');

        $record = $DB->get_record('local_enrollocus_activity', [
            'userid'     => $event->userid,
            'courseid'   => $event->courseid,
            'cmid'       => $event->contextinstanceid,
            'actiondate' => $today,
        ]);

        if ($record) {
            $record->viewcount++;
            $record->lastaccess = time();
            $DB->update_record('local_enrollocus_activity', $record);
        } else {
            $DB->insert_record('local_enrollocus_activity', (object) [
                'userid'     => $event->userid,
                'courseid'   => $event->courseid,
                'cmid'       => $event->contextinstanceid,
                'actiondate' => $today,
                'viewcount'  => 1,
                'lastaccess' => time(),
            ]);
        }
    }

    private static function get_or_create_completion(int $userid, int $courseid): \stdClass {
        global $DB;

        $record = $DB->get_record('local_enrollocus_completion', [
            'userid' => $userid, 'courseid' => $courseid,
        ]);

        if (!$record) {
            $record = (object) [
                'userid'          => $userid,
                'courseid'        => $courseid,
                'timecompleted'   => null,
                'percentcomplete' => 0,
                'activitiestotal' => 0,
                'activitiesdone'  => 0,
                'timemodified'    => time(),
            ];
            $record->id = $DB->insert_record('local_enrollocus_completion', $record);
        }

        return $record;
    }
}