<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM player.
//
//   ?t=TOKEN  a learner's personal link. No Moodle account needed; tracked.
//   ?id=N     a SCORM manager's preview. Nothing is saved.
//
// This is a bare page rather than a themed one: the content looks for its API
// on this window, and Moodle's own scripts (RequireJS in particular) get in the way.

if (isset($_GET['t'])) {
    // Learners are identified by the token alone, so no session is needed.
    define('NO_MOODLE_COOKIES', true);
}
require_once(__DIR__ . '/../../../config.php');

use local_enrollocus\scorm\manager;

$token = optional_param('t', '', PARAM_ALPHANUM);
$scoid = optional_param('sco', 0, PARAM_INT);
$context = context_system::instance();

$PAGE->set_url(new moodle_url('/local/enrollocus/scorm/play.php'));
$PAGE->set_context($context);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex');

if (isset($_GET['t'])) {
    if (!manager::confirm_place($token)) {
        http_response_code(403);
        echo $OUTPUT->render_from_template('local_enrollocus/scorm_player', [
            'title' => get_string('scorm_place_lost_title', 'local_enrollocus'),
            'error' => get_string('scorm_place_lost', 'local_enrollocus'),
        ]);
        die;
    }
    $learner = manager::get_learner_by_token($token);
    if (!$learner) {
        http_response_code(404);
        echo $OUTPUT->render_from_template('local_enrollocus/scorm_player', [
            'title' => get_string('scorm_badlink_title', 'local_enrollocus'),
            'error' => get_string('scorm_badlink', 'local_enrollocus'),
        ]);
        die;
    }
    $packageid = $learner->packageid;
    $params = ['t' => $token];
} else {
    require_login(null, false);
    require_capability('local/enrollocus:managescorm', $context);
    $learner = null;
    $packageid = required_param('id', PARAM_INT);
    $params = ['id' => $packageid];
}

$package = $DB->get_record('local_enrollocus_scorm', ['id' => $packageid], '*', MUST_EXIST);
$scos = $DB->get_records('local_enrollocus_scorm_sco', ['packageid' => $packageid], 'sortorder ASC');
$tracks = $learner
    ? $DB->get_records('local_enrollocus_scorm_trk', ['learnerid' => $learner->id], '', 'scoid, completion, success')
    : [];
$isdone = function($sco) use ($tracks) {
    $track = $tracks[$sco->id] ?? null;
    return $track && ($track->completion === 'completed' || $track->success !== 'unknown');
};

// Open what was asked for, else the first unfinished item, else the first.
$current = $scos[$scoid] ?? null;
foreach ($scos as $sco) {
    if ($current) {
        break;
    }
    if (!$isdone($sco)) {
        $current = $sco;
    }
}
$current = $current ?: reset($scos);

if ($learner) {
    manager::record_launch($learner, $current);
}

$items = [];
$next = null;
$seen = false;
foreach ($scos as $sco) {
    $itemurl = (new moodle_url('/local/enrollocus/scorm/play.php', $params + ['sco' => $sco->id]))->out(false);
    if ($seen && $next === null) {
        $next = $itemurl;
    }
    $seen = $seen || $sco->id === $current->id;
    $items[] = [
        'title'   => $sco->title !== '' ? $sco->title : $package->name,
        'url'     => $itemurl,
        'current' => $sco->id === $current->id,
        'done'    => $isdone($sco),
    ];
}

$base = $CFG->wwwroot . '/local/enrollocus/';
$library = $package->scormversion === '1.2' ? 'scorm12' : 'scorm2004';
$version = get_config('local_enrollocus', 'version');
echo $OUTPUT->render_from_template('local_enrollocus/scorm_player', [
    'title'      => $package->name,
    'preview'    => !$learner,
    'backurl'    => (new moodle_url('/local/enrollocus/scorm/view.php', ['id' => $packageid]))->out(false),
    'hasmenu'    => count($items) > 1,
    'items'      => $items,
    'nexturl'    => $next,
    'libraryurl' => "{$base}thirdparty/scorm-again/{$library}.min.js?v={$version}",
    'playerurl'  => "{$base}scorm/player.js?v={$version}",
    // JSON_HEX_TAG keeps "</script>" in a name from ending the script block.
    'config'     => json_encode([
        'version'   => $package->scormversion,
        'launch'    => manager::get_launch_url($current, $learner ? $token : 'preview'),
        // Learners' saved state is fetched by the player instead: on a page reload,
        // the old page sends its last progress only after this one was generated.
        'cmi'       => $learner ? null : manager::get_initial_cmi($package, $current, null),
        'commiturl' => $learner ? "{$base}scorm/track.php?t={$token}&sco={$current->id}" : null,
    ], JSON_HEX_TAG | JSON_HEX_AMP),
]);
