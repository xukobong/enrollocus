<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - open share link: enter a name and email to get into a course.
//
// Public, like the player. There is no session, so nothing here can act for a
// logged-in Moodle user.

define('NO_MOODLE_COOKIES', true);
require_once(__DIR__ . '/../../../config.php');

use local_enrollocus\scorm\manager;

$code = optional_param('c', '', PARAM_ALPHANUM);

$PAGE->set_url(new moodle_url('/local/enrollocus/scorm/join.php'));
$PAGE->set_context(context_system::instance());

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex');
// Keep other sites from framing the form.
header('X-Frame-Options: SAMEORIGIN');

$show = function(array $data) use ($OUTPUT) {
    echo $OUTPUT->render_from_template('local_enrollocus/scorm_join', $data);
    die;
};

$package = $code !== '' ? $DB->get_record('local_enrollocus_scorm', ['opentoken' => $code]) : null;
if (!$package) {
    http_response_code(404);
    $show([
        'title'   => get_string('scorm_badlink_title', 'local_enrollocus'),
        'message' => get_string('scorm_badlink', 'local_enrollocus'),
    ]);
}

$cookie = 'enrollocus_scorm_' . $package->id;
$data = [
    'title'  => $package->name,
    'action' => (new moodle_url('/local/enrollocus/scorm/join.php', ['c' => $code]))->out(false),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = optional_param('name', '', PARAM_RAW);
    $email = optional_param('email', '', PARAM_RAW);
    // People never see the "website" field; form-filling bots do.
    if (optional_param('website', '', PARAM_RAW) !== '') {
        $show($data + ['message' => get_string('scorm_join_emailed', 'local_enrollocus')]);
    }

    [$outcome, $learner] = manager::join($package, $name, $email);
    if ($outcome === 'joined') {
        // Remember the learner on this browser, so the same link can continue.
        setcookie($cookie, $learner->token, [
            'expires'  => time() + YEARSECS,
            'path'     => (parse_url($CFG->wwwroot, PHP_URL_PATH) ?: '') . '/local/enrollocus/scorm/',
            'secure'   => strpos($CFG->wwwroot, 'https://') === 0,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        header('Location: ' . manager::get_link($learner)->out(false), true, 303);
        die;
    }
    if ($outcome !== 'badname' && $outcome !== 'bademail') {
        $show($data + ['message' => get_string('scorm_join_' . $outcome, 'local_enrollocus')]);
    }
    $data += [
        'error' => get_string('scorm_join_' . $outcome, 'local_enrollocus'),
        'name'  => $name,
        'email' => $email,
    ];
}

$known = manager::get_learner_by_token(clean_param($_COOKIE[$cookie] ?? '', PARAM_ALPHANUM));
if ($known && $known->packageid === $package->id) {
    $data['continueurl'] = manager::get_link($known)->out(false);
    $data['continuelabel'] = get_string('scorm_join_continue', 'local_enrollocus', $known->name);
}

$closed = manager::open_link_closed($package);
if ($closed !== null) {
    $data['message'] = isset($data['continueurl']) ? '' : get_string('scorm_join_' . $closed, 'local_enrollocus');
} else {
    $data['form'] = true;
}
$show($data);
