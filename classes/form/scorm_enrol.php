<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - enrol learners on a SCORM package.

namespace local_enrollocus\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class scorm_enrol extends \moodleform {

    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'enrolheader', get_string('scorm_enrol', 'local_enrollocus'));
        $mform->addElement('textarea', 'learners', get_string('scorm_learners', 'local_enrollocus'),
            ['rows' => 5, 'cols' => 60, 'placeholder' => "Ada Obi, ada@example.com\nSam Bello, sam@example.com"]);
        $mform->setType('learners', PARAM_RAW_TRIMMED);
        $mform->addRule('learners', null, 'required');
        $mform->addElement('static', 'learnershint', '', get_string('scorm_learners_hint', 'local_enrollocus'));

        $mform->addElement('advcheckbox', 'sendemail', '', get_string('scorm_sendemail', 'local_enrollocus'));

        $this->add_action_buttons(false, get_string('scorm_enrol', 'local_enrollocus'));
    }
}
