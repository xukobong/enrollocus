<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - answer a SCORM learner's request for their data, or to delete it.
//
// Moodle's own data requests need a Moodle account, which these learners do
// not have. The address is only ever posted, to keep it out of server logs.

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_enrollocus\scorm\manager;

require_login(null, false);

$context = context_system::instance();
require_capability('local/enrollocus:managescorm', $context);

$email = core_text::strtolower(trim(optional_param('email', '', PARAM_RAW)));
$action = optional_param('action', '', PARAM_ALPHA);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$url = new moodle_url('/local/enrollocus/scorm/privacy.php');
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('scorm_privacy', 'local_enrollocus'));
$PAGE->set_heading(get_string('scorm_privacy', 'local_enrollocus'));

$courses = [];
if ($email !== '') {
    require_sesskey();
    $courses = manager::get_personal_data($email);
}

if ($courses && $action === 'download') {
    $json = json_encode(['email' => $email, 'courses' => $courses],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    send_file($json, 'learner-data.json', 0, 0, true, true, 'application/json');
}

if ($courses && $action === 'delete') {
    if ($confirm) {
        manager::delete_personal_data($email);
        redirect($url, get_string('scorm_privacy_deleted', 'local_enrollocus'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('scorm_privacy_confirm', 'local_enrollocus', (object) ['email' => s($email), 'count' => count($courses)]),
        new moodle_url($url, ['email' => $email, 'action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]), $url);
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_enrollocus/scorm_privacy', [
    'actionurl'  => $url->out(false),
    'libraryurl' => (new moodle_url('/local/enrollocus/scorm/index.php'))->out(false),
    'sesskey'    => sesskey(),
    'email'      => $email,
    'searched'   => $email !== '',
    'found'      => !empty($courses),
    'courses'    => $courses,
]);
echo $OUTPUT->footer();
