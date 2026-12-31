<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - upload a SCORM package.

require_once(__DIR__ . '/../../../config.php');
require_login(null, false);

$context = context_system::instance();
require_capability('local/enrollocus:managescorm', $context);

$libraryurl = new moodle_url('/local/enrollocus/scorm/index.php');
$PAGE->set_url(new moodle_url('/local/enrollocus/scorm/upload.php'));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('scorm_upload', 'local_enrollocus'));
$PAGE->set_heading(get_string('scorm_upload', 'local_enrollocus'));
$PAGE->navbar->add(get_string('scorm_library', 'local_enrollocus'), $libraryurl);

$form = new \local_enrollocus\form\scorm_package();
$error = null;

if ($form->is_cancelled()) {
    redirect($libraryurl);
} else if ($data = $form->get_data()) {
    core_php_time_limit::raise(300);
    raise_memory_limit(MEMORY_EXTRA);
    try {
        $id = \local_enrollocus\scorm\manager::create_package($form->get_zip(), trim($data->name));
        redirect(new moodle_url('/local/enrollocus/scorm/view.php', ['id' => $id]),
            get_string('scorm_uploaded', 'local_enrollocus'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        if ($e->module !== 'local_enrollocus') {
            throw $e;
        }
        // Something is wrong with the package itself: say so above the form.
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
if ($error !== null) {
    echo $OUTPUT->notification($error, 'error');
}
$form->display();
echo $OUTPUT->footer();
