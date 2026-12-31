<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM library: every package, with its learner counts.

require_once(__DIR__ . '/../../../config.php');

use local_enrollocus\scorm\manager;

require_login(null, false);

$context = context_system::instance();
require_capability('local/enrollocus:managescorm', $context);

$PAGE->set_url(new moodle_url('/local/enrollocus/scorm/index.php'));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('scorm_library', 'local_enrollocus'));
$PAGE->set_heading(get_string('scorm_library', 'local_enrollocus'));

$rows = $DB->get_records('local_enrollocus_scorm', null, 'timecreated DESC, id DESC');
$summaries = manager::get_summaries();

$anylearners = false;
$packages = [];
foreach ($rows as $row) {
    $summary = $summaries[$row->id];
    $anylearners = $anylearners || $summary->enrolled > 0;
    $packages[] = [
        'name'       => $row->name,
        'version'    => $row->scormversion,
        'uploaded'   => userdate($row->timecreated, get_string('strftimedate', 'langconfig')),
        'learners'   => $summary->enrolled,
        'completion' => manager::format_percent($summary->completionrate),
        'passrate'   => manager::format_percent($summary->passrate),
        'avgscore'   => manager::format_percent($summary->avgscore),
        'url'        => (new moodle_url('/local/enrollocus/scorm/view.php', ['id' => $row->id]))->out(false),
        'previewurl' => (new moodle_url('/local/enrollocus/scorm/play.php', ['id' => $row->id]))->out(false),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_enrollocus/scorm_library', [
    'uploadurl'   => (new moodle_url('/local/enrollocus/scorm/upload.php'))->out(false),
    'privacyurl'  => (new moodle_url('/local/enrollocus/scorm/privacy.php'))->out(false),
    'haspackages' => !empty($packages),
    'packages'    => $packages,
    'download'    => $anylearners ? $OUTPUT->download_dataformat_selector(
        get_string('scorm_download_all', 'local_enrollocus'),
        new moodle_url('/local/enrollocus/scorm/export.php'), 'format', ['sesskey' => sesskey()]) : '',
]);
echo $OUTPUT->footer();
