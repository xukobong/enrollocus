<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - report export.
//
// Downloads enrolments / completions / summary data as csv, excel, json, html
// or ods using Moodle's core dataformat writer. Guarded by sesskey + the
// local/enrollocus:export capability (course context for drill-downs, system
// context for the site-wide summary - admins only).

require_once(__DIR__ . '/../../config.php');
require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$what     = optional_param('what', 'enrolments', PARAM_ALPHA);
$format   = optional_param('format', 'csv', PARAM_ALPHA);
require_sesskey();

$allowedformats = ['csv', 'excel', 'json', 'html', 'ods'];
if (!in_array($format, $allowedformats, true)) {
    $format = 'csv';
}

if ($courseid > 0) {
    $course = get_course($courseid);
    $context = context_course::instance($course->id);
    require_capability('local/enrollocus:viewcourse', $context);
    require_capability('local/enrollocus:export', $context);
    $scope = 'course' . $courseid;
} else {
    $context = context_system::instance();
    require_capability('local/enrollocus:viewsitewide', $context);
    require_capability('local/enrollocus:export', $context);
    $scope = 'sitewide';
}

global $DB;

/** @var array Human-readable column labels used by every export flavour. */
$S = [
    'course'      => get_string('col_course', 'local_enrollocus'),
    'user'        => get_string('col_user', 'local_enrollocus'),
    'enrolmethod' => get_string('col_enrolmethod', 'local_enrollocus'),
    'enrolledon'  => get_string('col_enrolledon', 'local_enrollocus'),
    'status'      => get_string('col_status', 'local_enrollocus'),
    'percent'     => get_string('col_percent', 'local_enrollocus'),
    'completedon' => get_string('col_completedon', 'local_enrollocus'),
    'activities'  => get_string('col_activities', 'local_enrollocus'),
    'lastaccess'  => get_string('col_lastaccess', 'local_enrollocus'),
    'risk'        => get_string('col_risk', 'local_enrollocus'),
    'enrolled'    => get_string('summary_enrolled', 'local_enrollocus'),
    'completed'   => get_string('summary_completed', 'local_enrollocus'),
    'active'      => get_string('summary_activelearners', 'local_enrollocus'),
    'atrisk'      => get_string('summary_atrisk', 'local_enrollocus'),
    'avgpct'      => get_string('summary_avgcompletion', 'local_enrollocus'),
    'avgrisk'     => get_string('summary_avgrisk', 'local_enrollocus'),
    'newenrol'    => get_string('summary_newenrolments', 'local_enrollocus'),
    'comptrack'   => get_string('col_completiontracking', 'local_enrollocus'),
    'notrack'     => get_string('completion_off', 'local_enrollocus'),
    'yes'         => get_string('yes', 'core'),
    'no'          => get_string('no', 'core'),
];

$filename = 'enrollocus-' . $scope;

if ($what === 'summary') {
    // Site-wide or single course summary row(s) from today's precomputed stats.
    $columns = [
        'course'    => $S['course'],
        'enrolled'  => $S['enrolled'],
        'completed' => $S['completed'],
        'active'    => $S['active'],
        'atrisk'    => $S['atrisk'],
        'avgpct'    => $S['avgpct'],
        'avgrisk'   => $S['avgrisk'],
        'newenrol'  => $S['newenrol'],
        'comptrack' => $S['comptrack'],
    ];

    $today = strtotime('today midnight');
    $conditions = ['statdate' => $today];
    if ($courseid > 0) {
        $conditions['courseid'] = $courseid;
    }
    $rows = $DB->get_records('local_enrollocus_stats_daily', $conditions);
    $outrows = [];
    foreach ($rows as $row) {
        $course = $DB->get_record('course', ['id' => $row->courseid], 'id, fullname');
        $comptrack = $row->completiontracking
            ? $S['yes']
            : $S['no'] . ' (' . $S['notrack'] . ')';
        $outrows[] = (object) [
            'course'    => $course ? $course->fullname : (string) $row->courseid,
            'enrolled'  => (int) $row->enrolledcount,
            'completed' => (int) $row->completedcount,
            'active'    => (int) $row->activelearners,
            'atrisk'    => (int) $row->atriskcount,
            'avgpct'    => (float) $row->avgcompletionpct . '%',
            'avgrisk'   => (float) $row->avgriskscore,
            'newenrol'  => (int) $row->newenrolments,
            'comptrack' => $comptrack,
        ];
    }

    if ($what === 'enrolments' || $what === 'completions') {
        $usercols = 'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename';
        if ($what === 'enrolments') {
$columns = [
                'user'        => $S['user'],
                'enrolmethod' => $S['enrolmethod'],
                'enrolledon'  => $S['enrolledon'],
                'status'      => $S['status'],
                'lastaccess'  => $S['lastaccess'],
                'risk'        => $S['risk'],
                'percent'     => $S['percent'],
            ];

            $sql = "SELECT e.userid, e.enrolmethod, e.timeenrolled, e.status,
                           c.percentcomplete, c.riskscore, a.lastaccess, {$usercols}
                      FROM {local_enrollocus_enrol} e
                      JOIN {user} u ON u.id = e.userid AND u.deleted = 0
                 LEFT JOIN {local_enrollocus_completion} c ON c.userid = e.userid AND c.courseid = e.courseid
                 LEFT JOIN (SELECT userid, MAX(lastaccess) AS lastaccess
                              FROM {local_enrollocus_activity} WHERE courseid = :cid
                          GROUP BY userid) a ON a.userid = e.userid
                     WHERE e.courseid = :cid2
                  ORDER BY u.lastname ASC, u.firstname ASC";
            $outrows = [];
            foreach ($DB->get_records_sql($sql, ['cid' => $courseid, 'cid2' => $courseid]) as $r) {
                $outrows[] = (object) [
                    'user'        => fullname($r),
                    'enrolmethod' => $r->enrolmethod,
                    'enrolledon'  => userdate($r->timeenrolled),
                    'status'      => $r->status,
                    'lastaccess'  => $r->lastaccess ? userdate($r->lastaccess) : '',
                    'risk'        => (float) ($r->riskscore ?? 0),
                    'percent'     => (float) ($r->percentcomplete ?? 0) . '%',
                ];
            }
        } else if ($what === 'completions') {
$columns = [
                'user'        => $S['user'],
                'percent'     => $S['percent'],
                'completedon' => $S['completedon'],
                'activities'  => $S['activities'],
                'lastaccess'  => $S['lastaccess'],
                'risk'        => $S['risk'],
            ];

            $sql = "SELECT c.userid, c.percentcomplete, c.timecompleted, c.activitiesdone,
                           c.activitiestotal, c.riskscore, a.lastaccess, {$usercols}
                      FROM {local_enrollocus_completion} c
                      JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                 LEFT JOIN (SELECT userid, MAX(lastaccess) AS lastaccess
                              FROM {local_enrollocus_activity} WHERE courseid = :cid
                          GROUP BY userid) a ON a.userid = c.userid
                     WHERE c.courseid = :cid2
                  ORDER BY u.lastname ASC, u.firstname ASC";
            $outrows = [];
            foreach ($DB->get_records_sql($sql, ['cid' => $courseid, 'cid2' => $courseid]) as $r) {
                $outrows[] = (object) [
                    'user'        => fullname($r),
                    'percent'     => (float) $r->percentcomplete . '%',
                    'completedon' => $r->timecompleted ? userdate($r->timecompleted) : '',
                    'activities'  => (int) $r->activitiesdone . ' / ' . (int) $r->activitiestotal,
                    'lastaccess'  => $r->lastaccess ? userdate($r->lastaccess) : '',
                    'risk'        => (float) ($r->riskscore ?? 0),
                ];
            }
        } else {
            throw new moodle_exception('invalidexport', 'local_enrollocus');
        }
    }
}

\core\dataformat\writer::download_as_dataformat($filename, $format, $columns, $outrows);