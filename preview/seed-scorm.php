<?php
// Enrollocus preview - sample SCORM course with three learners (CLI only).
//
// Run from the Moodle root:  php seed-scorm.php /path/to/sample-scorm

define('CLI_SCRIPT', true);
require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/filelib.php');

use local_enrollocus\scorm\manager;

if ($DB->record_exists('local_enrollocus_scorm', [])) {
    mtrace('SCORM library is not empty - skipping.');
    exit(0);
}
\core\session\manager::set_user(get_admin());

$files = [];
foreach (glob($argv[1] . '/*') as $path) {
    $files[basename($path)] = $path;
}
$zip = get_file_packer('application/zip')->archive_to_storage($files, context_user::instance($USER->id)->id,
    'user', 'draft', file_get_unused_draft_itemid(), '/', 'fire-safety.zip');
$packageid = manager::create_package($zip);

manager::enrol($packageid, [
    ['name' => 'Ada Demo', 'email' => 'ada@example.com'],
    ['name' => 'Bola Demo', 'email' => 'bola@example.com'],
    ['name' => 'Chidi Demo', 'email' => 'chidi@example.com'],
], false);

// Show what results look like: one pass, one in progress, one not started.
$sco = $DB->get_record('local_enrollocus_scorm_sco', ['packageid' => $packageid], '*', MUST_EXIST);
$results = [
    'ada@example.com'  => ['completionStatus' => 'completed', 'successStatus' => 'passed',
        'totalTimeSeconds' => 312, 'score' => ['raw' => 100, 'min' => 0, 'max' => 100]],
    'bola@example.com' => ['completionStatus' => 'incomplete', 'totalTimeSeconds' => 95],
];
foreach ($results as $email => $result) {
    $learner = $DB->get_record('local_enrollocus_scorm_user', ['packageid' => $packageid, 'email' => $email]);
    manager::record_launch($learner, $sco);
    manager::save_track($learner, $sco, $result);
}
manager::save_open_link($packageid, true);
mtrace('Seeded the sample SCORM course.');
