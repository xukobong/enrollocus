<?php
defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_enrollocus_get_dashboard_data' => [
        'classname'    => 'local_enrollocus\external\get_dashboard_data',
        'methodname'   => 'execute',
        'description'  => 'Returns precomputed enrollment/completion/telemetry stats for the dashboard, site-wide or per course.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'local/enrollocus:viewsitewide,local/enrollocus:viewcourse',
    ],
    'local_enrollocus_get_course_detail' => [
        'classname'    => 'local_enrollocus\external\get_course_detail',
        'methodname'   => 'execute',
        'description'  => 'Returns paginated per-user enrolment and completion rows for one course.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'local/enrollocus:viewcourse,local/enrollocus:export',
    ],
    'local_enrollocus_get_chart_data' => [
        'classname'    => 'local_enrollocus\external\get_chart_data',
        'methodname'   => 'execute',
        'description'  => 'Returns time-series and health data for the dashboard trend/status charts.',
        'type'         => 'read',
        'ajax'         => true,
        'capabilities' => 'local/enrollocus:viewsitewide,local/enrollocus:viewcourse',
    ],
];