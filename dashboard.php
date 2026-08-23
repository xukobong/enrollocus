<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - dashboard entry point.
//
// Serves two views:
//   - courseid=0 (default): site-wide summary cards, requires local/enrollocus:viewsitewide
//   - courseid=N: summary cards + per-learner drill-down tables, requires local/enrollocus:viewcourse
//
// TODO Phase 2: charts (Chart.js), CSV export, email digests, cohort-scoped views,
//               learner own-progress view, multi-tenancy.

require_once(__DIR__ . '/../../config.php');
require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);

if ($courseid > 0) {
    $course = get_course($courseid);
    $context = context_course::instance($course->id);
    require_capability('local/enrollocus:viewcourse', $context);
    $PAGE->set_course($course);
    $heading = $course->fullname;
} else {
    $context = context_system::instance();
    require_capability('local/enrollocus:viewsitewide', $context);
    $heading = get_string('pluginname', 'local_enrollocus');
}

$pageurl = new moodle_url('/local/enrollocus/dashboard.php', ['courseid' => $courseid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('pluginname', 'local_enrollocus'));
$PAGE->set_heading($heading);

// The AMD module polls the webservices; tell it how often and for which course.
$pollinterval = (int) get_config('local_enrollocus', 'pollinterval');
if ($pollinterval <= 0) {
    $pollinterval = 30;
}
$PAGE->requires->js_call_amd('local_enrollocus/dashboard', 'init', [$courseid, $pollinterval]);

$renderer = $PAGE->get_renderer('local_enrollocus');

echo $OUTPUT->header();
echo $renderer->render_dashboard($courseid);
echo $OUTPUT->footer();