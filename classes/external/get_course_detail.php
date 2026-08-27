<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - per-course drill-down webservice for the dashboard's
// Enrolments / Completions tables.
//
// Supports server-side search, ordering (by name or by risk score) and paging
// so real rosters of any size stay browsable and cheap to fetch.

namespace local_enrollocus\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;
use external_multiple_structure;

/**
 * Paginated, searchable and sortable per-user enrolment and completion rows.
 */
class get_course_detail extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_REQUIRED),
            'limit'    => new external_value(PARAM_INT, 'Rows per page', VALUE_DEFAULT, 50),
            'offset'   => new external_value(PARAM_INT, 'Row offset, 0-based', VALUE_DEFAULT, 0),
            'search'   => new external_value(PARAM_TEXT, 'Filter by first/last name', VALUE_DEFAULT, ''),
            'orderby'  => new external_value(PARAM_ALPHA, 'Sort: name|riskscore', VALUE_DEFAULT, 'name'),
        ]);
    }

    public static function execute(int $courseid, int $limit = 50, int $offset = 0, string $search = '', string $orderby = 'name'): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'limit'    => $limit,
            'offset'   => $offset,
            'search'   => $search,
            'orderby'  => $orderby,
        ]);
        $courseid = (int) $params['courseid'];
        $limit = max(1, min((int) $params['limit'], 500));
        $offset = max(0, (int) $params['offset']);
        $search = trim((string) $params['search']);
        $orderby = in_array($params['orderby'], ['name', 'riskscore'], true) ? $params['orderby'] : 'name';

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
                     WHERE courseid = :cid
                  GROUP BY userid
                   ) a ON a.userid = e.userid
              WHERE e.courseid = :cid2
                AND e.status = 'active'
                AND c.timecompleted IS NULL
                AND (a.lastaccess IS NULL OR a.lastaccess < :cutoff)",
            ['cid' => $courseid, 'cid2' => $courseid, 'cutoff' => $atriskcutoff]
        );
        $atriskmap = array_fill_keys($atrisk, true);

        // Latest per-user activity in this course (added in PHP, avoids a second
        // join and keeps the paged SQL simple/portable).
        $lastaccessmap = $DB->get_records_sql(
            "SELECT userid, MAX(lastaccess) AS lastaccess
               FROM {local_enrollocus_activity}
              WHERE courseid = :cid
           GROUP BY userid",
            ['cid' => $courseid]
        );

        // Portable name search across first name and last name.
        $searchclause = '';
        $searchparams = [];
        if ($search !== '') {
            $likelast = $DB->sql_like('u.lastname', ':search1');
            $likefirst = $DB->sql_like('u.firstname', ':search2');
            $searchclause = " AND ({$likelast} OR {$likefirst})";
            $searchparams['search1'] = '%' . $search . '%';
            $searchparams['search2'] = '%' . $search . '%';
        }

        $orderclause = 'ORDER BY u.lastname ASC, u.firstname ASC';
        if ($orderby === 'riskscore') {
            $orderclause = 'ORDER BY COALESCE(c.riskscore, 0) DESC, u.lastname ASC, u.firstname ASC';
        }

        // Fields fullname() needs, kept un-prefixed so the helper sees a plain user record.
        $usercols = 'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename';
// ---- Enrolments page ----------------------------------------------------.
        $enrolsql = "SELECT e.userid, e.enrolmethod, e.timeenrolled, e.status,
                            c.riskscore, c.percentcomplete AS enrolpct, {$usercols}
                       FROM {local_enrollocus_enrol} e
                       JOIN {user} u ON u.id = e.userid AND u.deleted = 0
                  LEFT JOIN {local_enrollocus_completion} c ON c.userid = e.userid AND c.courseid = e.courseid
                      WHERE e.courseid = :cid
                            {$searchclause}
                 {$orderclause}";
        $enrolrows = $DB->get_records_sql($enrolsql, ['cid' => $courseid] + $searchparams, $offset, $limit);

        $enrolcountsql = "SELECT COUNT(*)
                            FROM {local_enrollocus_enrol} e
                            JOIN {user} u ON u.id = e.userid AND u.deleted = 0
                           WHERE e.courseid = :cid
                                 {$searchclause}";
        $enroltotal = (int) $DB->get_field_sql($enrolcountsql, ['cid' => $courseid] + $searchparams);

        $outenrol = [];
        foreach ($enrolrows as $row) {
            $la = (int) ($lastaccessmap[$row->userid]->lastaccess ?? 0);
            $outenrol[] = [
                'userid'       => (int) $row->userid,
                'fullname'     => fullname($row),
                'enrolmethod'  => $row->enrolmethod,
                'timeenrolled' => userdate($row->timeenrolled),
                'status'       => $row->status,
                'atrisk'       => isset($atriskmap[$row->userid]),
                'riskscore'    => round((float) ($row->riskscore ?? 0), 1),
                'progresspct'  => round((float) ($row->enrolpct ?? 0), 1),
                'lastaccess'   => $la ? userdate($la) : '',
                'daysinactive' => $la ? max(0, (int) floor((time() - $la) / DAYSECS)) : null,
            ];
        }

        // ---- Completions page -------------------------------------------------.
        $compsql = "SELECT c.userid, c.percentcomplete, c.timecompleted, c.activitiesdone,
                           c.activitiestotal, c.riskscore, {$usercols}
                      FROM {local_enrollocus_completion} c
                      JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                     WHERE c.courseid = :cid
                           {$searchclause}
                {$orderclause}";
        $comprows = $DB->get_records_sql($compsql, ['cid' => $courseid] + $searchparams, $offset, $limit);

        $compcountsql = "SELECT COUNT(*)
                           FROM {local_enrollocus_completion} c
                           JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                          WHERE c.courseid = :cid
                                {$searchclause}";
        $comptotal = (int) $DB->get_field_sql($compcountsql, ['cid' => $courseid] + $searchparams);

        $outcomp = [];
        foreach ($comprows as $row) {
            $la = (int) ($lastaccessmap[$row->userid]->lastaccess ?? 0);
            $outcomp[] = [
                'userid'          => (int) $row->userid,
                'fullname'        => fullname($row),
                'percentcomplete' => (float) $row->percentcomplete,
                'timecompleted'   => $row->timecompleted ? userdate($row->timecompleted) : '',
                'activitiesdone'  => (int) $row->activitiesdone,
                'activitiestotal' => (int) $row->activitiestotal,
                'atrisk'          => isset($atriskmap[$row->userid]),
                'riskscore'       => round((float) ($row->riskscore ?? 0), 1),
                'lastaccess'      => $la ? userdate($la) : '',
                'daysinactive'    => $la ? max(0, (int) floor((time() - $la) / DAYSECS)) : null,
            ];
        }

        return [
            'courseid'    => $courseid,
            'generated'   => time(),
            'search'      => $search,
            'orderby'     => $orderby,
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
            'search'      => new external_value(PARAM_TEXT, 'Applied name search'),
            'orderby'     => new external_value(PARAM_TEXT, 'Applied sort key'),
            'enrolments'  => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Total matching enrolment rows in the course'),
                'rows'  => new external_multiple_structure(
                    new external_single_structure([
                        'userid'       => new external_value(PARAM_INT, 'User id'),
                        'fullname'     => new external_value(PARAM_TEXT, 'Formatted full name'),
                        'enrolmethod'  => new external_value(PARAM_TEXT, 'Enrolment method'),
                        'timeenrolled' => new external_value(PARAM_TEXT, 'Formatted enrolment date'),
                        'status'       => new external_value(PARAM_TEXT, 'active|suspended|expired'),
                        'atrisk'       => new external_value(PARAM_BOOL, 'Enrolled, incomplete and inactive past the at-risk window'),
                        'riskscore'    => new external_value(PARAM_FLOAT, '0-100 risk score'),
                        'progresspct'  => new external_value(PARAM_FLOAT, 'Current completion percentage'),
                        'lastaccess'   => new external_value(PARAM_TEXT, 'Formatted last activity date, empty if none'),
                        'daysinactive' => new external_value(PARAM_INT, 'Days since last activity, null if never', VALUE_DEFAULT, null),
                    ])
                ),
            ]),
            'completions' => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Total matching completion rows in the course'),
                'rows'  => new external_multiple_structure(
                    new external_single_structure([
                        'userid'          => new external_value(PARAM_INT, 'User id'),
                        'fullname'        => new external_value(PARAM_TEXT, 'Formatted full name'),
                        'percentcomplete' => new external_value(PARAM_FLOAT, 'Completion percentage'),
                        'timecompleted'   => new external_value(PARAM_TEXT, 'Formatted completion date, empty if not completed'),
                        'activitiesdone'  => new external_value(PARAM_INT, 'Completed activities'),
                        'activitiestotal' => new external_value(PARAM_INT, 'Total tracked activities'),
                        'atrisk'          => new external_value(PARAM_BOOL, 'Enrolled, incomplete and inactive past the at-risk window'),
                        'riskscore'       => new external_value(PARAM_FLOAT, '0-100 risk score'),
                        'lastaccess'      => new external_value(PARAM_TEXT, 'Formatted last activity date, empty if none'),
                        'daysinactive'    => new external_value(PARAM_INT, 'Days since last activity, null if never', VALUE_DEFAULT, null),
                    ])
                ),
            ]),
        ]);
    }
}