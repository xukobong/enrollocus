<?php
namespace local_enrollocus\external;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;
use external_multiple_structure;

/**
 * Webservice endpoint the dashboard's AMD JS module polls for fresh numbers.
 * Reads only from the precomputed stats_daily table — cheap, safe to poll
 * every 30-60s without hammering the DB.
 */
class get_dashboard_data extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id, or 0 for site-wide', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(int $courseid = 0): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        $courseid = $params['courseid'];

        if ($courseid > 0) {
            $context = \context_course::instance($courseid);
            self::validate_context($context);
            require_capability('local/enrollocus:viewcourse', $context);

            $conditions = ['courseid' => $courseid];
        } else {
            $context = \context_system::instance();
            self::validate_context($context);
            require_capability('local/enrollocus:viewsitewide', $context);

            $conditions = [];
        }

        $today = strtotime('today midnight');
        $conditions['statdate'] = $today;

        $rows = $DB->get_records('local_enrollocus_stats_daily', $conditions);

        // Cheap batched course-name lookup (no N+1 on the poll path).
        $coursenames = [];
        if ($rows) {
            $coursenames = $DB->get_records_list('course', 'id', array_keys($rows), '', 'id, fullname, shortname');
        }

        $out = [];
        foreach ($rows as $row) {
            $course = $coursenames[$row->courseid] ?? null;
            $out[] = [
                'courseid'           => (int) $row->courseid,
                'fullname'           => $course ? $course->fullname : '',
                'shortname'          => $course ? $course->shortname : '',
                'enrolledcount'      => (int) $row->enrolledcount,
                'completedcount'     => (int) $row->completedcount,
                'activelearners'     => (int) $row->activelearners,
                'avgcompletionpct'   => (float) $row->avgcompletionpct,
                'atriskcount'        => (int) $row->atriskcount,
                'avgriskscore'       => (float) $row->avgriskscore,
                'newenrolments'      => (int) $row->newenrolments,
                'completiontracking' => (int) $row->completiontracking,
            ];
        }

        // Courses the current user may open in the dashboard (drives the
        // quick-jump selector). Site-wide lists visible courses; a course view
        // lists the user's own courses with the course-level capability.
        $sitewide = $courseid === 0;
        $availablecourses = [];
        foreach (\local_enrollocus\helper::get_visible_courses($sitewide) as $ac) {
            $availablecourses[] = [
                'id'       => (int) $ac->id,
                'fullname' => $ac->fullname,
                'shortname' => $ac->shortname,
            ];
        }

        return [
            'generated'         => time(),
            'courses'           => $out,
            'availablecourses'  => $availablecourses,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'generated'         => new external_value(PARAM_INT, 'Unix timestamp this snapshot was read'),
            'courses'           => new external_multiple_structure(
                new external_single_structure([
                    'courseid'           => new external_value(PARAM_INT, 'Course id'),
                    'fullname'           => new external_value(PARAM_TEXT, 'Course full name'),
                    'shortname'          => new external_value(PARAM_TEXT, 'Course short name'),
                    'enrolledcount'      => new external_value(PARAM_INT, 'Active enrollments'),
                    'completedcount'     => new external_value(PARAM_INT, 'Users who completed the course'),
                    'activelearners'     => new external_value(PARAM_INT, 'Active in last 7 days'),
                    'avgcompletionpct'   => new external_value(PARAM_FLOAT, 'Average completion percent'),
                    'atriskcount'        => new external_value(PARAM_INT, 'Enrolled, incomplete, inactive 14+ days'),
                    'avgriskscore'       => new external_value(PARAM_FLOAT, 'Average learner risk score 0-100'),
                    'newenrolments'      => new external_value(PARAM_INT, 'New enrolments today'),
                    'completiontracking' => new external_value(PARAM_INT, '1 when the course tracks activity completion'),
                ])
            ),
            'availablecourses'  => new external_multiple_structure(
                new external_single_structure([
                    'id'       => new external_value(PARAM_INT, 'Course id'),
                    'fullname' => new external_value(PARAM_TEXT, 'Course full name'),
                    'shortname' => new external_value(PARAM_TEXT, 'Course short name'),
                ])
            ),
        ]);
    }
}