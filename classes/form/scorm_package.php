<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM package upload form.

namespace local_enrollocus\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class scorm_package extends \moodleform {

    protected function definition() {
        global $CFG;
        $mform = $this->_form;

        $mform->addElement('filepicker', 'packagefile', get_string('scorm_file', 'local_enrollocus'), null,
            ['accepted_types' => ['.zip'], 'maxbytes' => get_max_upload_file_size($CFG->maxbytes)]);
        $mform->addRule('packagefile', null, 'required');

        $mform->addElement('text', 'name', get_string('scorm_name', 'local_enrollocus'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);
        $mform->addElement('static', 'namehint', '', get_string('scorm_name_hint', 'local_enrollocus'));

        $this->add_action_buttons(true, get_string('scorm_upload', 'local_enrollocus'));
    }

    /**
     * The uploaded zip, still in the user's draft area.
     *
     * @return \stored_file|null
     */
    public function get_zip(): ?\stored_file {
        $files = $this->get_draft_files('packagefile');
        return $files ? reset($files) : null;
    }
}
