<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM library: every package, with its learner counts.

require_once(__DIR__ . '/../../../config.php');
require_login(null, false);

$context = context_system::instance();
require_capability('local/enrollocus:managescorm', $context);

$PAGE->set_url(new moodle_url('/local/enrollocus/scorm/index.php'));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('scorm_library', 'local_enrollocus'));
$PAGE->set_heading(get_string('scorm_library', 'local_enrollocus'));

$rows = $DB->get_records_sql(
    "SELECT p.id, p.name, p.scormversion, p.timecreated,
            COUNT(l.id) AS learners,
            SUM(CASE WHEN l.status IN ('completed', 'passed') THEN 1 ELSE 0 END) AS completed
       FROM {local_enrollocus_scorm} p
  LEFT JOIN {local_enrollocus_scorm_user} l ON l.packageid = p.id
   GROUP BY p.id, p.name, p.scormversion, p.timecreated
   ORDER BY p.timecreated DESC, p.id DESC"
);

$packages = [];
foreach ($rows as $row) {
    $packages[] = [
        'name'       => $row->name,
        'version'    => $row->scormversion,
        'uploaded'   => userdate($row->timecreated, get_string('strftimedate', 'langconfig')),
        'learners'   => (int) $row->learners,
        'completed'  => (int) $row->completed,
        'url'        => (new moodle_url('/local/enrollocus/scorm/view.php', ['id' => $row->id]))->out(false),
        'previewurl' => (new moodle_url('/local/enrollocus/scorm/play.php', ['id' => $row->id]))->out(false),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_enrollocus/scorm_library', [
    'uploadurl'   => (new moodle_url('/local/enrollocus/scorm/upload.php'))->out(false),
    'haspackages' => !empty($packages),
    'packages'    => $packages,
]);
echo $OUTPUT->footer();
