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

// SCORM library.
$string['enrollocus:managescorm'] = 'Upload SCORM packages, enrol learners and see their results';
$string['scorm_library'] = 'SCORM library';
$string['scorm_package'] = 'Course';
$string['scorm_version'] = 'SCORM version';
$string['scorm_uploadedon'] = 'Uploaded';
$string['scorm_learners'] = 'Learners';
$string['scorm_empty'] = 'No SCORM courses yet. Upload one to get started.';
$string['scorm_upload'] = 'Upload SCORM course';
$string['scorm_uploaded'] = 'Course uploaded. You can enrol learners now.';
$string['scorm_file'] = 'SCORM package (.zip)';
$string['scorm_name'] = 'Course name';
$string['scorm_name_hint'] = 'Leave empty to use the title from the package. Only upload packages you trust: they run their own code on this site.';
$string['scorm_preview'] = 'Preview';
$string['scorm_preview_note'] = 'Preview: nothing is saved';
$string['scorm_delete'] = 'Delete course';
$string['scorm_delete_confirm'] = 'Delete "{$a}" with all its learners and results? This cannot be undone.';
$string['scorm_deleted'] = 'Course deleted.';
$string['scorm_enrol'] = 'Enrol learners';
$string['scorm_learners_hint'] = 'One per line: name, email. Learners do not need a Moodle account; each gets a personal link.';
$string['scorm_sendemail'] = 'Email each new learner their link';
$string['scorm_enrolled'] = 'Learners enrolled: {$a}.';
$string['scorm_enrolled_existing'] = 'Already enrolled: {$a}.';
$string['scorm_enrolled_invalid'] = 'Skipped, no valid email address: {$a}';
$string['scorm_nolearners'] = 'No learners enrolled yet.';
$string['scorm_score'] = 'Score';
$string['scorm_time'] = 'Time spent';
$string['scorm_completionrate'] = 'Completion rate';
$string['scorm_passrate'] = 'Pass rate';
$string['scorm_avgscore'] = 'Average score';
$string['scorm_avgtime'] = 'Average time';
$string['scorm_enrolledon'] = 'Enrolled on';
$string['scorm_startedon'] = 'Started on';
$string['scorm_download'] = 'Download results as';
$string['scorm_download_all'] = 'Download results of all courses as';
$string['scorm_link'] = 'Personal link';
$string['scorm_linkoff'] = 'Link turned off';
$string['scorm_turnoff'] = 'Turn off link';
$string['scorm_turnon'] = 'Turn on link';
$string['scorm_invite'] = 'Email link';
$string['scorm_reinvite'] = 'Email link again';
$string['scorm_invite_queued'] = 'The link will be emailed to {$a} shortly.';
$string['scorm_remove_confirm'] = 'Remove {$a} and their results? This cannot be undone.';
$string['scorm_status_notstarted'] = 'Not started';
$string['scorm_status_incomplete'] = 'In progress';
$string['scorm_status_completed'] = 'Completed';
$string['scorm_status_passed'] = 'Passed';
$string['scorm_status_failed'] = 'Failed';
$string['scorm_contents'] = 'Course contents';
$string['scorm_finished'] = 'Your progress has been sent. You can close this page.';
$string['scorm_finished_preview'] = 'End of preview.';
$string['scorm_unsaved'] = 'Your latest progress could not be saved. Check your connection and keep this page open.';
$string['scorm_loadfailed'] = 'The course could not be opened. Check your connection and reload this page.';
$string['scorm_badlink_title'] = 'This link does not work';
$string['scorm_badlink'] = 'It may have been turned off or copied incompletely. Ask the person who sent it to you for a new one.';
$string['scorm_invite_subject'] = 'Your course: {$a->course}';
$string['scorm_invite_body'] = 'Hi {$a->name},

You have been enrolled on "{$a->course}".

Open your course here:
{$a->link}

You do not need an account. This link is personal to you and keeps your progress, so please do not share it.

{$a->site}';
$string['scorm_error_badzip'] = 'This file could not be opened as a zip.';
$string['scorm_error_nomanifest'] = 'This is not a SCORM package: it has no imsmanifest.xml.';
$string['scorm_error_badmanifest'] = 'The imsmanifest.xml in this package could not be read.';
$string['scorm_error_nolaunch'] = 'This package does not say which page to open first.';
$string['scorm_error_email'] = 'The email could not be sent.';
