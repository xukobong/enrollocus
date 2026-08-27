<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Enrollocus';
$string['task_recompute_stats'] = 'Recompute Enrollocus dashboard stats';

$string['enrollocus:viewsitewide'] = 'View site-wide Enrollocus dashboard';
$string['enrollocus:viewcourse'] = 'View course-level Enrollocus dashboard';
$string['enrollocus:viewcohort'] = 'View cohort-scoped Enrollocus dashboard';
$string['enrollocus:viewown'] = 'View own progress in Enrollocus';
$string['enrollocus:export'] = 'Export Enrollocus reports';

// Settings.
$string['settings_pollinterval'] = 'Dashboard poll interval (seconds)';
$string['settings_pollinterval_desc'] = 'How often the live dashboard refetches data from the server.';
$string['settings_atriskdays'] = 'At-risk threshold (days)';
$string['settings_atriskdays_desc'] = 'Enrolled, incomplete learners with no activity for this many days are flagged at-risk. This window also anchors the 0-100 risk score ramp.';
$string['settings_trenddays'] = 'Trend chart window (days)';
$string['settings_trenddays_desc'] = 'How many days of history the enrolment / activity / completion charts cover (7-90).';

// Summary cards.
$string['summary_enrolled'] = 'Enrolled';
$string['summary_completed'] = 'Completed';
$string['summary_activelearners'] = 'Active learners';
$string['summary_atrisk'] = 'At-risk';
$string['summary_avgcompletion'] = 'Average completion';
$string['summary_avgrisk'] = 'Risk score';
$string['summary_newenrolments'] = 'New today';

// Toolbar / navigation.
$string['course_selector'] = 'Course';
$string['sitewide_label'] = 'Site-wide';
$string['filter_courses'] = 'Filter courses';
$string['sort_label'] = 'Sort by';
$string['sort_name'] = 'Name';
$string['sort_risk'] = 'Risk score';

// Charts.
$string['chart_trend'] = 'Activity trend';
$string['chart_status'] = 'Completion status';
$string['chart_coursehealth'] = 'Course health';
$string['chart_newenrolments'] = 'New enrolments';
$string['chart_enrolled'] = 'Enrolled';
$string['chart_active'] = 'Active learners';
$string['chart_completed'] = 'Completed';
$string['chart_inprogress'] = 'In progress';
$string['chart_notstarted'] = 'Not started';
$string['chart_atrisk'] = 'At risk';
$string['chart_available_from'] = 'Charts need a few days of data; numbers appear after the scheduled task has run for a few days.';

// Tables.
$string['table_enrolments'] = 'Enrolments';
$string['table_completions'] = 'Completions';
$string['course_overview'] = 'Course overview';
$string['col_course'] = 'Course';
$string['col_user'] = 'User';
$string['col_enrolmethod'] = 'Enrolment method';
$string['col_enrolledon'] = 'Enrolled on';
$string['col_status'] = 'Status';
$string['col_percent'] = 'Completion';
$string['col_completedon'] = 'Completed on';
$string['col_activities'] = 'Activities';
$string['col_lastaccess'] = 'Last access';
$string['col_risk'] = 'Risk';
$string['col_completiontracking'] = 'Completion tracking';
$string['completion_off'] = 'tracking off';

// Export.
$string['export'] = 'Export';
$string['export_enrolments'] = 'Export enrolments';
$string['export_completions'] = 'Export completions';
$string['export_summary'] = 'Export summary';

// Risk / freshness.
$string['atrisk_legend'] = 'At-risk: no activity for at least';
$string['risk_high'] = 'High risk (70-100)';
$string['risk_medium'] = 'Medium risk (40-69)';
$string['risk_low'] = 'Low risk (0-39)';

// Misc.
$string['filter_placeholder'] = 'Filter by name';
$string['lastupdated'] = 'Last updated {$a} ago';
$string['showing_of'] = 'Showing {$a->shown} of {$a->total}';
$string['pager_page_of'] = 'Page {$a->page} of {$a->total}';
$string['no_records'] = 'No records found';
$string['no_course_selected'] = 'This is the site-wide view. Select a course to see the per-learner enrolment and completion tables.';
$string['invalidexport'] = 'Invalid export request';