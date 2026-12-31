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
$string['scorm_open'] = 'Open share link';
$string['scorm_open_active'] = 'Let anyone with the link join';
$string['scorm_open_link'] = 'Link to share';
$string['scorm_open_expiry'] = 'Stop new learners after';
$string['scorm_open_limit'] = 'Most learners who can join';
$string['scorm_open_limit_hint'] = '0 for no limit. Turning the link off, its date passing or its places running out only stops new learners: those who have joined keep their course.';
$string['scorm_open_limit_error'] = 'Enter a whole number, or 0 for no limit.';
$string['scorm_open_verify'] = 'Confirm email addresses: learners get into the course from an email, not straight from the form. If places are limited, a place is kept for 24 hours until the learner opens that email\'s link';
$string['scorm_open_closed_expired'] = 'The date has passed, so nobody new can join.';
$string['scorm_open_closed_full'] = 'All places are taken, so nobody new can join.';
$string['scorm_open_renew'] = 'Replace this link with a new one';
$string['scorm_open_renew_hint'] = 'The old link stops working. Learners who have joined are not affected.';
$string['scorm_open_renewed'] = 'New link made. The old one no longer works.';
$string['scorm_unconfirmed'] = 'email not confirmed';
$string['scorm_joined'] = 'joined by share link';
$string['scorm_source'] = 'Enrolled by';
$string['scorm_source_link'] = 'Share link';
$string['scorm_source_manager'] = 'Manager';
$string['scorm_join_intro'] = 'Enter your details to open this course. No account or password is needed.';
$string['scorm_join_privacy'] = 'The people running this course will see your name, email address and results.';
$string['scorm_join_name'] = 'Your name';
$string['scorm_join_email'] = 'Email address';
$string['scorm_join_submit'] = 'Open the course';
$string['scorm_join_continue'] = 'Continue as {$a}';
$string['scorm_join_other'] = 'Not you? Enter your own details:';
$string['scorm_join_badname'] = 'Enter your name, without any web address.';
$string['scorm_join_bademail'] = 'Enter a valid email address.';
$string['scorm_join_exists'] = 'This email address is already enrolled. To protect your results, open the course from your personal link. If that link is still active, we will email it to you again.';
$string['scorm_join_emailed'] = 'Check your email: we are sending you a link that opens the course.';
$string['scorm_join_off'] = 'This link has been turned off. Ask the person who shared it for a new one.';
$string['scorm_join_expired'] = 'The time to join this course has passed. Ask the person who shared the link.';
$string['scorm_join_full'] = 'All places on this course are taken. Ask the person who shared the link.';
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
$string['scorm_place_lost_title'] = 'This course is full';
$string['scorm_place_lost'] = 'Your place was kept for 24 hours and has since gone to someone else. Ask the person who shared the course.';
$string['scorm_invite_hold'] = 'Places are limited. Open the link within 24 hours of signing up to keep yours.';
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

$string['scorm_privacy'] = 'Learner data requests';
$string['scorm_privacy_intro'] = 'Find everything held about a SCORM learner, to send them a copy or delete it. First make sure the request really comes from this email address.';
$string['scorm_privacy_find'] = 'Find learner';
$string['scorm_privacy_none'] = 'Nothing is held for this email address.';
$string['scorm_privacy_download'] = 'Download their data';
$string['scorm_privacy_delete'] = 'Delete their data';
$string['scorm_privacy_confirm'] = 'Delete {$a->email} and their results from all courses ({$a->count})? This cannot be undone.';
$string['scorm_privacy_deleted'] = 'The learner\'s data has been deleted.';
$string['privacy:path:enrol'] = 'Enrolment';
$string['privacy:path:completion'] = 'Progress';
$string['privacy:path:activity'] = 'Activity';
$string['privacy:path:results'] = 'Results';
$string['privacy:path:uploads'] = 'Uploaded courses';
$string['privacy:metadata:local_enrollocus_enrol'] = 'Course enrolments, for the dashboard.';
$string['privacy:metadata:local_enrollocus_completion'] = 'Course progress and risk score, for the dashboard.';
$string['privacy:metadata:local_enrollocus_activity'] = 'Daily count of activity views, for the dashboard.';
$string['privacy:metadata:local_enrollocus_scorm'] = 'SCORM courses, with who uploaded them.';
$string['privacy:metadata:local_enrollocus_scorm_user'] = 'Learners enrolled on SCORM courses, with their overall result. They need no Moodle account.';
$string['privacy:metadata:local_enrollocus_scorm_trk'] = 'Learners\' progress and answers in each part of a SCORM course.';
$string['privacy:metadata:field:userid'] = 'The user.';
$string['privacy:metadata:field:courseid'] = 'The course.';
$string['privacy:metadata:field:enrolmethod'] = 'How the user was enrolled.';
$string['privacy:metadata:field:timeenrolled'] = 'When the user was enrolled.';
$string['privacy:metadata:field:status'] = 'The current status.';
$string['privacy:metadata:field:timemodified'] = 'When the record last changed.';
$string['privacy:metadata:field:timecompleted'] = 'When the course was completed.';
$string['privacy:metadata:field:percentcomplete'] = 'How much of the course is complete.';
$string['privacy:metadata:field:activitiestotal'] = 'Number of activities that count towards completion.';
$string['privacy:metadata:field:activitiesdone'] = 'Number of those activities completed.';
$string['privacy:metadata:field:riskscore'] = 'Estimated risk of not finishing, from 0 to 100.';
$string['privacy:metadata:field:cmid'] = 'The activity viewed.';
$string['privacy:metadata:field:actiondate'] = 'The day.';
$string['privacy:metadata:field:viewcount'] = 'Number of views that day.';
$string['privacy:metadata:field:lastaccess'] = 'The last access.';
$string['privacy:metadata:field:createdby'] = 'The user who uploaded the course.';
$string['privacy:metadata:field:timecreated'] = 'When the record was created.';
$string['privacy:metadata:field:packageid'] = 'The SCORM course.';
$string['privacy:metadata:field:name'] = 'The learner\'s name.';
$string['privacy:metadata:field:email'] = 'The learner\'s email address.';
$string['privacy:metadata:field:token'] = 'The secret part of the learner\'s personal link.';
$string['privacy:metadata:field:active'] = 'Whether the personal link works.';
$string['privacy:metadata:field:selfenrolled'] = 'Whether the learner joined by the open share link.';
$string['privacy:metadata:field:heldtill'] = 'Until when a place is kept while the email address is not confirmed.';
$string['privacy:metadata:field:score'] = 'The score.';
$string['privacy:metadata:field:totaltime'] = 'The time spent.';
$string['privacy:metadata:field:timeinvited'] = 'When the learner was emailed their link.';
$string['privacy:metadata:field:timestarted'] = 'When the learner first opened the course.';
$string['privacy:metadata:field:learnerid'] = 'The learner.';
$string['privacy:metadata:field:scoid'] = 'The part of the course.';
$string['privacy:metadata:field:completion'] = 'Whether the part was completed.';
$string['privacy:metadata:field:success'] = 'Whether the part was passed.';
$string['privacy:metadata:field:cmidata'] = 'What the course saved about the learner, such as answers and position.';
$string['privacy:metadata:scormpackage'] = 'SCORM courses are given the learner\'s name and an id, as the SCORM standard requires. A course made to do so could send them elsewhere.';
$string['privacy:metadata:scormpackage:learnerid'] = 'An id for the learner.';
