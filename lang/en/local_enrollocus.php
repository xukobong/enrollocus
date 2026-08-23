<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Enrollocus';
$string['task_recompute_stats'] = 'Recompute Enrollocus dashboard stats';

$string['enrollocus:viewsitewide'] = 'View site-wide Enrollocus dashboard';
$string['enrollocus:viewcourse'] = 'View course-level Enrollocus dashboard';
$string['enrollocus:viewcohort'] = 'View cohort-scoped Enrollocus dashboard';
$string['enrollocus:viewown'] = 'View own progress in Enrollocus';
$string['enrollocus:export'] = 'Export Enrollocus reports';

// Dashboard page.
$string['summary_enrolled'] = 'Enrolled';
$string['summary_completed'] = 'Completed';
$string['summary_activelearners'] = 'Active learners';
$string['summary_atrisk'] = 'At-risk';
$string['summary_avgcompletion'] = 'Average completion';
$string['table_enrolments'] = 'Enrolments';
$string['table_completions'] = 'Completions';
$string['col_user'] = 'User';
$string['col_enrolmethod'] = 'Enrolment method';
$string['col_enrolledon'] = 'Enrolled on';
$string['col_status'] = 'Status';
$string['col_percent'] = 'Completion';
$string['col_completedon'] = 'Completed on';
$string['col_activities'] = 'Activities';
$string['filter_placeholder'] = 'Filter by name';
$string['lastupdated'] = 'Last updated {$a} ago';
$string['showing_of'] = 'Showing {$a->shown} of {$a->total}';
$string['no_records'] = 'No records found';
$string['no_course_selected'] = 'This is the site-wide view. Select a course to see the per-learner enrolment and completion tables.';