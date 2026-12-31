<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - the SCORM player's saved progress: GET reads it, POST saves it.
//
// The learner's token is the credential: there is no session, so there is
// nothing for a forged cross-site request to ride on.

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);
require_once(__DIR__ . '/../../../config.php');

use local_enrollocus\scorm\manager;

$token = required_param('t', PARAM_ALPHANUM);
$scoid = required_param('sco', PARAM_INT);

header('Content-Type: application/json; charset=utf-8');

$learner = manager::get_learner_by_token($token);
$sco = $learner
    ? $DB->get_record('local_enrollocus_scorm_sco', ['id' => $scoid, 'packageid' => $learner->packageid])
    : null;
if (!$sco) {
    http_response_code(403);
    die(json_encode(['result' => false, 'errorCode' => 101]));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Cache-Control: no-store');
    $package = $DB->get_record('local_enrollocus_scorm', ['id' => $learner->packageid], '*', MUST_EXIST);
    die(json_encode([
        'saveid' => manager::get_saveid($sco, $learner),
        'cmi'    => manager::get_initial_cmi($package, $sco, $learner),
    ]));
}

// SCORM allows 64 KB of suspend data; 1 MB leaves ample room for interactions.
$body = file_get_contents('php://input', false, null, 0, 1048577);
$data = strlen($body) <= 1048576 ? json_decode($body, true) : null;
if (!is_array($data)) {
    http_response_code(400);
    die(json_encode(['result' => false, 'errorCode' => 101]));
}

manager::save_track($learner, $sco, $data);
echo json_encode(['result' => true, 'errorCode' => 0]);
