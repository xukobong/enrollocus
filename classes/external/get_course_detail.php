<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - per-course drill-down webservice for the dashboard's
// Enrolments / Completions tables.

namespace local_enrollocus\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;
use external_multiple_structure;

/**
 * Paginated per-user enrolment and completion rows for one course.
 *
 * Read-only drill-down behind the dashboard tables; rosters can be large so
 * the client always pages through with limit/offset rather than pulling
 * everything at once.
 */
class get_course_detail extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
            'limit'    => new external_value(PARAM_INT, 'Rows per page', VALUE_DEFAULT, 50),
            'offset'   => new external_value(PARAM_INT, 'Row offset, 0-based', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(int $courseid, int $limit = 50, int $offset = 0): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'limit'    => $limit,
            'offset'   => $offset,
        ]);
        $courseid = $params['courseid'];
        $limit = max(1, min($params['limit'], 500));
        $offset = max(0, $params['offset']);

        $context = \context_course::instance($courseid);
        self::validate_context($context);
        require_capability('local/enrollocus:viewcourse', $context);

        // Same at-risk definition as the scheduled task: enrolled & active,
        // not completed, no activity for the configured at-risk window.
        $atriskdays = (int) get_config('local_enrollocus', 'atriskdays');
        if ($atriskdays <= 0) {
            $atriskdays = 14;
        }
        $atriskcutoff = time() - ($atriskdays * DAYSECS);

        $atrisk = $DB->get_fieldset_sql(
            "SELECT DISTINCT e.userid
               FROM {local_enrollocus_enrol} e
          LEFT JOIN {local_enrollocus_completion} c
                 ON c.userid = e.userid AND c.courseid = e.courseid
          LEFT JOIN (
                    SELECT userid, MAX(lastaccess) AS lastaccess
                      FROM {local_enrollocus_activity}
                     WHERE courseid = ?
                  GROUP BY userid
                   ) a ON a.userid = e.userid
              WHERE e.courseid = ?
                AND e.status = 'active'
                AND c.timecompleted IS NULL
                AND (a.lastaccess IS NULL OR a.lastaccess < ?)",
            [$courseid, $courseid, $atriskcutoff]
        );
        $atriskmap = array_fill_keys($atrisk, true);

        // Fields fullname() needs, kept un-prefixed so the helper sees a plain user record.
        $usercols = 'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename';

        $enrolsql = "SELECT e.userid, e.enrolmethod, e.timeenrolled, e.status, {$usercols}
                       FROM {local_enrollocus_enrol} e
                       JOIN {user} u ON u.id = e.userid AND u.deleted = 0
                      WHERE e.courseid = ?
                   ORDER BY u.lastname ASC, u.firstname ASC";
        $enrolrows = $DB->get_records_sql($enrolsql, [$courseid], $offset, $limit);
        $enroltotal = $DB->count_records('local_enrollocus_enrol', ['courseid' => $courseid]);

        $outenrol = [];
        foreach ($enrolrows as $row) {
            $outenrol[] = [
                'userid'       => (int) $row->userid,
                'fullname'     => fullname($row),
                'enrolmethod'  => $row->enrolmethod,
                'timeenrolled' => userdate($row->timeenrolled),
                'status'       => $row->status,
                'atrisk'       => isset($atriskmap[$row->userid]),
            ];
        }

        $compsql = "SELECT c.userid, c.percentcomplete, c.timecompleted, c.activitiestotal, c.activitiesdone, {$usercols}
                      FROM {local_enrollocus_completion} c
                      JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                     WHERE c.courseid = ?
                  ORDER BY u.lastname ASC, u.firstname ASC";
        $comprows = $DB->get_records_sql($compsql, [$courseid], $offset, $limit);
        $comptotal = $DB->count_records('local_enrollocus_completion', ['courseid' => $courseid]);

        $outcomp = [];
        foreach ($comprows as $row) {
            $outcomp[] = [
                'userid'          => (int) $row->userid,
                'fullname'        => fullname($row),
                'percentcomplete' => (float) $row->percentcomplete,
                'timecompleted'   => $row->timecompleted ? userdate($row->timecompleted) : '',
                'activitiesdone'  => (int) $row->activitiesdone,
                'activitiestotal' => (int) $row->activitiestotal,
                'atrisk'          => isset($atriskmap[$row->userid]),
            ];
        }

        return [
            'courseid'    => $courseid,
            'generated'   => time(),
            'enrolments'  => [
                'total' => $enroltotal,
                'rows'  => $outenrol,
            ],
            'completions' => [
                'total' => $comptotal,
                'rows'  => $outcomp,
            ],
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid'    => new external_value(PARAM_INT, 'Course id'),
            'generated'   => new external_value(PARAM_INT, 'Unix timestamp this snapshot was read'),
            'enrolments'  => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Total enrolment rows in the course'),
                'rows'  => new external_multiple_structure(
                    new external_single_structure([
                        'userid'       => new external_value(PARAM_INT, 'User id'),
                        'fullname'     => new external_value(PARAM_TEXT, 'Formatted full name'),
                        'enrolmethod'  => new external_value(PARAM_TEXT, 'Enrolment method'),
                        'timeenrolled' => new external_value(PARAM_TEXT, 'Formatted enrolment date'),
                        'status'       => new external_value(PARAM_TEXT, 'active|suspended|expired'),
                        'atrisk'       => new external_value(PARAM_BOOL, 'Enrolled, incomplete and inactive past the at-risk window'),
                    ])
                ),
            ]),
            'completions' => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Total completion rows in the course'),
                'rows'  => new external_multiple_structure(
                    new external_single_structure([
                        'userid'          => new external_value(PARAM_INT, 'User id'),
                        'fullname'        => new external_value(PARAM_TEXT, 'Formatted full name'),
                        'percentcomplete' => new external_value(PARAM_FLOAT, 'Completion percentage'),
                        'timecompleted'   => new external_value(PARAM_TEXT, 'Formatted completion date, empty if not completed'),
                        'activitiesdone'  => new external_value(PARAM_INT, 'Completed activities'),
                        'activitiestotal' => new external_value(PARAM_INT, 'Total tracked activities'),
                        'atrisk'          => new external_value(PARAM_BOOL, 'Enrolled, incomplete and inactive past the at-risk window'),
                    ])
                ),
            ]),
        ]);
    }
}