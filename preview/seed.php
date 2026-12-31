<?php
// Enrollocus preview - demo data seeder (CLI only).
//
// Creates one course with completion tracking, 3 modules, 5 demo students +
// the admin user enrolled, marks some modules complete (which fires the real
// Moodle events our observers listen to), and plants activity rows so the
// dashboard has something to show: enrolments, completions, active learners
// and at-risk flags.
//
// Run inside the web container:  php seed.php

define('CLI_SCRIPT', true);

global $CFG; // Defined by config.php below; declared here so static analysis is happy.

require(__DIR__ . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/lib/completionlib.php');
require_once($CFG->dirroot . '/lib/enrollib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/user/lib.php');

// Creating modules checks capabilities, so act as the admin.
\core\session\manager::set_user(get_admin());

// NOTE FOR STATIC ANALYSERS: everything below the bootstrap (create_course,
// completion_info, enrol_get_plugin, is_enrolled, ...) is a real Moodle core
// API loaded by config.php/lib/setup.php at runtime. The IDE flags these
// because the Moodle source is not part of this workspace - they are false
// positives, not bugs.

// Runtime-safe fallback for the completion-tracking constant (real value from
// lib/completion/completion_completion.php; the guard makes this a no-op when
// completionlib is loaded, which it always is here).
if (!defined('COMPLETION_TRACKING_MANUAL')) {
    define('COMPLETION_TRACKING_MANUAL', 1);
}
if (!function_exists('mtrace')) {
    function mtrace(string $message): void {
        fwrite(STDOUT, $message . PHP_EOL);
    }
}
if (!function_exists('cli_heading')) {
    function cli_heading(string $text): void {
        mtrace('== ' . $text . ' ==');
    }
}

global $DB;

cli_heading('Seeding Enrollocus demo data');

// 1. Course with completion tracking enabled.
$course = $DB->get_record('course', ['shortname' => 'demo1']);
if (!$course) {
    $course = create_course((object) [
        'fullname'        => 'Demo Course 1',
        'shortname'       => 'demo1',
        'category'        => 1,
        'enablecompletion' => 1,
    ]);
    mtrace('Created course: ' . $course->fullname);
}

$cinfo = new completion_info($course);
if (!$cinfo->is_enabled()) {
    $DB->set_field('course', 'enablecompletion', 1, ['id' => $course->id]);
    $course = $DB->get_record('course', ['id' => $course->id]);
    $cinfo = new completion_info($course);
    mtrace('Enabled completion tracking on: ' . $course->fullname);
}

// 2. Three page modules with manual completion tracking.
$mods = [];
// Pages only: Moodle adds an announcements forum by itself.
$pagemodule = $DB->get_field('modules', 'id', ['name' => 'page']);
$existing = $DB->get_records('course_modules', ['course' => $course->id, 'module' => $pagemodule]);
foreach ($existing as $cm) {
    $mods[$cm->id] = $cm;
}
for ($i = count($mods) + 1; $i <= 3; $i++) {
    $modinfo = (object) [
        'modulename' => 'page',
        'course'     => $course->id,
        'name'       => 'Demo Module ' . $i,
        'section'    => 0,
        'visible'    => 1,
        'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
        'display'    => 5,
        'printintro' => 0,
        'printlastmodified' => 1,
        'contentformat' => FORMAT_HTML,
        'content'    => '<p>Demo content for the Enrollocus preview.</p>',
        'completion' => COMPLETION_TRACKING_MANUAL,
    ];
    $cmid = create_module($modinfo)->coursemodule;
    $mods[$cmid] = get_coursemodule_from_id('page', $cmid, $course->id);
    mtrace('Created module: ' . $modinfo->name);
}
$cmids = array_keys($mods);
sort($cmids);

// 3. Manual enrolment instance + users.
$enrol = enrol_get_plugin('manual');
$manual = null;
foreach (enrol_get_instances($course->id, false) as $inst) {
    if ($inst->enrol === 'manual') {
        $manual = $inst;
    }
}
if (!$manual) {
    $manual = $enrol->add_default_instance($course);
}
$coursecontext = context_course::instance($course->id);
$studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
$managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager']);

$users = [];
for ($i = 1; $i <= 5; $i++) {
    $username = 'demostudent' . $i;
    $user = $DB->get_record('user', ['username' => $username]);
    if (!$user) {
        $userid = user_create_user((object) [
            'username'  => $username,
            'firstname' => 'Demo',
            'lastname'  => 'Student ' . $i,
            'email'     => $username . '@example.com',
            // On a public preview set DEMO_PASSWORD; the default is in a public repository.
            'password'  => getenv('DEMO_PASSWORD') ?: 'Demo1234!',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ]);
        $user = $DB->get_record('user', ['id' => $userid]);
        mtrace('Created user: ' . $username);
    }
    $users[$i] = $user;
    if (!is_enrolled($coursecontext, $user->id)) {
        $enrol->enrol_user($manual, $user->id, $studentrole, 0, 0);
        mtrace('Enrolled: ' . $username);
    }
}

$admin = get_admin();
if (!is_enrolled($coursecontext, $admin->id)) {
    $enrol->enrol_user($manual, $admin->id, $managerrole, 0, 0);
    mtrace('Enrolled admin into the course');
}

// 4. Mark modules complete for some users - fires the real
//    course_module_completion_updated events -> observer keeps the
//    completion table in sync (the pipeline under test).
$plan = [1 => 3, 2 => 3, 3 => 3, 4 => 1, 5 => 0];
foreach ($plan as $i => $done) {
    for ($n = 0; $n < $done; $n++) {
        $cm = get_coursemodule_from_id('page', $cmids[$n], $course->id);
        $cinfo->update_state($cm, COMPLETION_COMPLETE, $users[$i]->id);
    }
}
mtrace('Marked module completions (student 1-3 done, 4 partial, 5 none)');

// Fallback: if the observers did not fire (they should), write the completion
// rows directly so the demo still has data.
if ($DB->count_records('local_enrollocus_completion', ['courseid' => $course->id]) === 0) {
    mtrace('Observer rows not found - writing completion rows directly (check the observers!).');
    foreach ($plan as $i => $done) {
        $DB->insert_record('local_enrollocus_completion', (object) [
            'userid'          => $users[$i]->id,
            'courseid'        => $course->id,
            'timecompleted'   => $done === 3 ? time() : null,
            'percentcomplete' => round($done / 3 * 100, 2),
            'activitiestotal' => 3,
            'activitiesdone'  => $done,
            'timemodified'    => time(),
        ]);
    }
}

// 5. Activity rows (demo data, direct inserts): two learners active today,
//    one yesterday, one 20 days ago, one never -> at-risk flags appear.
$today = strtotime('today midnight');
$activity = [
    1 => [time() - 1200, 8],
    2 => [time() - 1800, 5],
    3 => [time() - 86400, 3],
    4 => [time() - (20 * DAYSECS), 1],
    5 => [null, 0],
];
foreach ($activity as $i => $spec) {
    [$lastaccess, $count] = $spec;
    if ($lastaccess === null || $DB->record_exists('local_enrollocus_activity', [
            'userid' => $users[$i]->id, 'courseid' => $course->id, 'cmid' => $cmids[0], 'actiondate' => $today])) {
        continue;
    }
    $DB->insert_record('local_enrollocus_activity', (object) [
        'userid'     => $users[$i]->id,
        'courseid'   => $course->id,
        'cmid'       => $cmids[0],
        'actiondate' => $today,
        'viewcount'  => $count,
        'lastaccess' => $lastaccess,
    ]);
}
mtrace('Planted activity rows (active + stale learners)');

mtrace('Done. Dashboard: ' . $CFG->wwwroot . '/local/enrollocus/dashboard.php?courseid=' . $course->id);
mtrace('Then run:  php admin/cli/scheduled_task.php --execute="\\local_enrollocus\\task\\recompute_stats"');