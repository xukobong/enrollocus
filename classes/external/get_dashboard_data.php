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

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'courseid'         => (int) $row->courseid,
                'enrolledcount'    => (int) $row->enrolledcount,
                'completedcount'   => (int) $row->completedcount,
                'activelearners'   => (int) $row->activelearners,
                'avgcompletionpct' => (float) $row->avgcompletionpct,
                'atriskcount'      => (int) $row->atriskcount,
            ];
        }

        return [
            'generated' => time(),
            'courses'   => $out,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'generated' => new external_value(PARAM_INT, 'Unix timestamp this snapshot was read'),
            'courses'   => new external_multiple_structure(
                new external_single_structure([
                    'courseid'         => new external_value(PARAM_INT, 'Course id'),
                    'enrolledcount'    => new external_value(PARAM_INT, 'Active enrollments'),
                    'completedcount'   => new external_value(PARAM_INT, 'Users who completed the course'),
                    'activelearners'   => new external_value(PARAM_INT, 'Active in last 7 days'),
                    'avgcompletionpct' => new external_value(PARAM_FLOAT, 'Average completion percent'),
                    'atriskcount'      => new external_value(PARAM_INT, 'Enrolled, incomplete, inactive 14+ days'),
                ])
            ),
        ]);
    }
}