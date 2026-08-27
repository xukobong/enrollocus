<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - chart dataset webservice.
//
// Returns time-series data (new enrolments, distinct active learners, new
// completions) plus per-course health numbers so the dashboard can paint its
// trend and status charts without aggregating the live logstore. Everything is
// read from the precomputed daily stats and roll-up tables.

namespace local_enrollocus\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;
use external_multiple_structure;

/**
 * Chart datasets for the Enrollocus dashboard.
 */
class get_chart_data extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id, or 0 for site-wide', VALUE_DEFAULT, 0),
            'days'     => new external_value(PARAM_INT, 'Number of days of history (7-90)', VALUE_DEFAULT, 14),
        ]);
    }

    public static function execute(int $courseid = 0, int $days = 14): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'days'     => $days,
        ]);
        $courseid = (int) $params['courseid'];
        $days = max(7, min((int) $params['days'], 90));

        if ($courseid > 0) {
            $context = \context_course::instance($courseid);
            self::validate_context($context);
            require_capability('local/enrollocus:viewcourse', $context);
        } else {
            $context = \context_system::instance();
            self::validate_context($context);
            require_capability('local/enrollocus:viewsitewide', $context);
        }

        $today = strtotime('today midnight');
        $start = $today - (($days - 1) * DAYSECS);

        // Day labels + map from "epoch day number" to array index.
        $labels = [];
        $daynum2idx = [];
        for ($i = 0; $i < $days; $i++) {
            $dayts = $start + ($i * DAYSECS);
            $labels[] = userdate($dayts, '%b %d');
            $daynum2idx[(int) ($dayts / DAYSECS)] = $i;
        }

        $newenrol = array_fill(0, $days, 0);
        $enrolled = array_fill(0, $days, 0);

        $wheresql = 'statdate >= :start AND statdate <= :today';
        $params = ['start' => $start, 'today' => $today];
        if ($courseid > 0) {
            $wheresql .= ' AND courseid = :courseid';
            $params['courseid'] = $courseid;
        }
        $srows = $DB->get_records_sql(
            "SELECT courseid, statdate, newenrolments, enrolledcount, atriskcount,
                    avgcompletionpct, avgriskscore, completiontracking
               FROM {local_enrollocus_stats_daily}
              WHERE {$wheresql}",
            $params
        );
        foreach ($srows as $row) {
            $idx = $daynum2idx[(int) ($row->statdate / DAYSECS)] ?? null;
            if ($idx === null) {
                continue;
            }
            $newenrol[$idx] += (int) $row->newenrolments;
            $enrolled[$idx] += (int) $row->enrolledcount;
        }

        // Distinct active users per day (rows pre-aggregated per course per day).
        $actsql = "SELECT FLOOR(lastaccess / 86400) AS daynum, userid
                     FROM {local_enrollocus_activity}
                    WHERE lastaccess >= :start AND lastaccess <= :today";
        $actparams = ['start' => $start, 'today' => $today + DAYSECS - 1];
        if ($courseid > 0) {
            $actsql .= ' AND courseid = :courseid';
            $actparams['courseid'] = $courseid;
        }
        $actdaily = [];
        $rs = $DB->get_recordset_sql($actsql, $actparams);
        foreach ($rs as $row) {
            $actdaily[$row->daynum][$row->userid] = true;
        }
        $rs->close();

        $active = array_fill(0, $days, 0);
        foreach ($actdaily as $daynum => $users) {
            $idx = $daynum2idx[(int) $daynum] ?? null;
            if ($idx !== null) {
                $active[$idx] = count($users);
            }
        }

        // New completions per day.
        $compsql = "SELECT FLOOR(timecompleted / 86400) AS daynum, COUNT(*) AS c
                      FROM {local_enrollocus_completion}
                     WHERE timecompleted IS NOT NULL AND timecompleted >= :start AND timecompleted <= :today";
        $compparams = ['start' => $start, 'today' => $today + DAYSECS - 1];
        if ($courseid > 0) {
            $compsql .= ' AND courseid = :courseid';
            $compparams['courseid'] = $courseid;
        }
        $compsql .= ' GROUP BY FLOOR(timecompleted / 86400)';
        $compdaily = $DB->get_records_sql($compsql, $compparams);

        $completions = array_fill(0, $days, 0);
        foreach ($compdaily as $daynum => $row) {
            $idx = $daynum2idx[(int) $daynum] ?? null;
            if ($idx !== null) {
                $completions[$idx] = (int) $row->c;
            }
        }

        // Today's per-course health (drives the site-wide health bar chart and
        // the course-view single record alike).
        $coursestats = [];
        $csql = "SELECT s.*
                   FROM {local_enrollocus_stats_daily} s
                  WHERE s.statdate = :today";
        $cparams = ['today' => $today];
        if ($courseid > 0) {
            $csql .= ' AND s.courseid = :courseid';
            $cparams['courseid'] = $courseid;
        }
        $csql .= ' ORDER BY s.enrolledcount DESC';
        $todayrows = $DB->get_records_sql($csql, $cparams);
        foreach ($todayrows as $row) {
            $course = $DB->get_record('course', ['id' => $row->courseid], 'id, fullname, shortname');
            if (!$course) {
                continue;
            }
            $coursestats[] = [
                'courseid'           => (int) $row->courseid,
                'fullname'           => $course->fullname,
                'shortname'          => $course->shortname,
                'enrolledcount'      => (int) $row->enrolledcount,
                'completedcount'     => (int) $row->completedcount,
                'atriskcount'        => (int) $row->atriskcount,
                'avgcompletionpct'   => (float) $row->avgcompletionpct,
                'avgriskscore'       => (float) $row->avgriskscore,
                'completiontracking' => (int) $row->completiontracking,
            ];
            if ($courseid === 0 && count($coursestats) >= 15) {
                break;
            }
        }

        // Completion status buckets (course view only): the roll-up completion
        // table now carries a row for every active enrolled learner, so these
        // buckets describe the whole roster, not just observed events.
        $buckets = [];
        if ($courseid > 0) {
            $rows = $DB->get_records(
                'local_enrollocus_completion',
                ['courseid' => $courseid],
                '',
                'timecompleted, percentcomplete, activitiesdone'
            );
            $completed = 0;
            $inprogress = 0;
            $notstarted = 0;
            foreach ($rows as $r) {
                if ($r->timecompleted) {
                    $completed++;
                } else if ($r->percentcomplete <= 0 && $r->activitiesdone <= 0) {
                    $notstarted++;
                } else {
                    $inprogress++;
                }
            }
            $buckets = [
                ['label' => get_string('chart_completed', 'local_enrollocus'), 'value' => $completed],
                ['label' => get_string('chart_inprogress', 'local_enrollocus'), 'value' => $inprogress],
                ['label' => get_string('chart_notstarted', 'local_enrollocus'), 'value' => $notstarted],
            ];
        }

        return [
            'courseid'      => $courseid,
            'generated'     => time(),
            'days'          => $days,
            'labels'        => $labels,
            'newenrolments' => $newenrol,
            'enrolled'      => $enrolled,
            'active'        => $active,
            'completions'   => $completions,
            'courses'       => $coursestats,
            'buckets'       => $buckets,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid'      => new external_value(PARAM_INT, 'Course id, 0 = site-wide'),
            'generated'     => new external_value(PARAM_INT, 'Unix timestamp of the snapshot'),
            'days'          => new external_value(PARAM_INT, 'Number of days covered'),
            'labels'        => new external_multiple_structure(new external_value(PARAM_TEXT, 'Day label')),
            'newenrolments' => new external_multiple_structure(new external_value(PARAM_INT, 'New enrolments that day')),
            'enrolled'      => new external_multiple_structure(new external_value(PARAM_INT, 'Total enrolled at end of that day')),
            'active'        => new external_multiple_structure(new external_value(PARAM_INT, 'Distinct active learners that day')),
            'completions'   => new external_multiple_structure(new external_value(PARAM_INT, 'New completions that day')),
            'courses'       => new external_multiple_structure(
                new external_single_structure([
                    'courseid'           => new external_value(PARAM_INT, 'Course id'),
                    'fullname'           => new external_value(PARAM_TEXT, 'Course full name'),
                    'shortname'          => new external_value(PARAM_TEXT, 'Course short name'),
                    'enrolledcount'      => new external_value(PARAM_INT, 'Active enrolments'),
                    'completedcount'     => new external_value(PARAM_INT, 'Completions'),
                    'atriskcount'        => new external_value(PARAM_INT, 'At-risk learners'),
                    'avgcompletionpct'   => new external_value(PARAM_FLOAT, 'Average completion %'),
                    'avgriskscore'       => new external_value(PARAM_FLOAT, 'Average risk score 0-100'),
                    'completiontracking' => new external_value(PARAM_INT, '1 if course has completion tracking'),
                ])
            ),
            'buckets'       => new external_multiple_structure(
                new external_single_structure([
                    'label' => new external_value(PARAM_TEXT, 'Bucket label'),
                    'value' => new external_value(PARAM_INT, 'Learners in this bucket'),
                ])
            ),
        ]);
    }
}