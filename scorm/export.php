<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - download SCORM results, one row per learner.
//
//   ?id=N  one course; without it, every course.
//
// Personal links are left out on purpose: they would let anyone holding the
// file open the courses as those learners.

require_once(__DIR__ . '/../../../config.php');
require_login(null, false);
require_sesskey();
require_capability('local/enrollocus:managescorm', context_system::instance());

$id     = optional_param('id', 0, PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

$filename = 'scorm-results';
if ($id) {
    $package = $DB->get_record('local_enrollocus_scorm', ['id' => $id], '*', MUST_EXIST);
    $filename = clean_filename($filename . '-' . $package->name);
}

$columns = [
    'course'    => get_string('scorm_package', 'local_enrollocus'),
    'name'      => get_string('col_user', 'local_enrollocus'),
    'email'     => get_string('email'),
    'status'    => get_string('col_status', 'local_enrollocus'),
    'score'     => get_string('scorm_score', 'local_enrollocus') . ' (%)',
    'time'      => get_string('scorm_time', 'local_enrollocus') . ' (h:mm:ss)',
    'source'    => get_string('scorm_source', 'local_enrollocus'),
    'enrolled'  => get_string('scorm_enrolledon', 'local_enrollocus'),
    'started'   => get_string('scorm_startedon', 'local_enrollocus'),
    'completed' => get_string('col_completedon', 'local_enrollocus'),
    'access'    => get_string('col_lastaccess', 'local_enrollocus'),
];

$learners = $DB->get_recordset_sql(
    'SELECT l.*, p.name AS course
       FROM {local_enrollocus_scorm_user} l
       JOIN {local_enrollocus_scorm} p ON p.id = l.packageid' .
    ($id ? ' WHERE p.id = :id' : '') . '
   ORDER BY p.name, p.id, l.name, l.id',
    $id ? ['id' => $id] : []
);

$date = function($time) {
    // Sortable, and read as a date by spreadsheets.
    return $time ? userdate($time, '%Y-%m-%d %H:%M', 99, false) : '';
};
\core\dataformat::download_data($filename, $format, $columns, $learners, function($l) use ($date) {
    return [
        'course'    => $l->course,
        'name'      => $l->name,
        'email'     => $l->email,
        'status'    => get_string('scorm_status_' . $l->status, 'local_enrollocus'),
        'score'     => $l->score === null ? '' : (float) $l->score,
        'time'      => sprintf('%d:%02d:%02d', intdiv($l->totaltime, 3600), intdiv($l->totaltime, 60) % 60, $l->totaltime % 60),
        'source'    => get_string($l->selfenrolled ? 'scorm_source_link' : 'scorm_source_manager', 'local_enrollocus'),
        'enrolled'  => $date($l->timecreated),
        'started'   => $date($l->timestarted),
        'completed' => $date($l->timecompleted),
        'access'    => $date($l->lastaccess),
    ];
});
$learners->close();
