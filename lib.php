<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Adds an "Enrollocus" tab into the course secondary navigation
 * for anyone with the course-level view capability.
 */
function local_enrollocus_extend_navigation_course($navigation, $course, $context) {
    if (!has_capability('local/enrollocus:viewcourse', $context)) {
        return;
    }

    $url = new moodle_url('/local/enrollocus/dashboard.php', ['courseid' => $course->id]);
    $navigation->add(
        get_string('pluginname', 'local_enrollocus'),
        $url,
        navigation_node::TYPE_CUSTOM,
        null,
        'enrollocus',
        new pix_icon('i/report', '')
    );
}