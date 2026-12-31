<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - settings of a SCORM package's open share link.

namespace local_enrollocus\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class scorm_open extends \moodleform {

    protected function definition() {
        $mform = $this->_form;
        $package = $this->_customdata['package'];

        $mform->addElement('header', 'openheader', get_string('scorm_open', 'local_enrollocus'));
        $mform->setExpanded('openheader', (bool) $package->openactive);

        $mform->addElement('advcheckbox', 'openactive', '', get_string('scorm_open_active', 'local_enrollocus'));

        if ($package->openactive) {
            $link = (new \moodle_url('/local/enrollocus/scorm/join.php', ['c' => $package->opentoken]))->out(false);
            $html = \html_writer::empty_tag('input', [
                'type' => 'text', 'readonly' => 'readonly', 'value' => $link, 'size' => 60,
                'class' => 'form-control', 'id' => 'scorm-openlink', 'onfocus' => 'this.select()',
                'aria-label' => get_string('scorm_open_link', 'local_enrollocus'),
            ]);
            $closed = \local_enrollocus\scorm\manager::open_link_closed($package);
            if ($closed !== null) {
                $html .= \html_writer::div(get_string('scorm_open_closed_' . $closed, 'local_enrollocus'), 'text-danger');
            }
            $mform->addElement('static', 'openlink', get_string('scorm_open_link', 'local_enrollocus'), $html);
        }

        $mform->addElement('date_time_selector', 'openexpiry', get_string('scorm_open_expiry', 'local_enrollocus'),
            ['optional' => true]);

        $mform->addElement('text', 'openlimit', get_string('scorm_open_limit', 'local_enrollocus'), ['size' => 6]);
        $mform->setType('openlimit', PARAM_RAW_TRIMMED);
        $mform->addElement('static', 'openlimithint', '', get_string('scorm_open_limit_hint', 'local_enrollocus'));

        $mform->addElement('advcheckbox', 'openverify', '', get_string('scorm_open_verify', 'local_enrollocus'));

        $mform->addElement('submit', 'saveopen', get_string('savechanges'));

        $this->set_data([
            'openactive' => $package->openactive,
            'openexpiry' => $package->openexpiry,
            'openlimit'  => $package->openlimit,
            'openverify' => $package->openverify,
        ]);
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!preg_match('/^\d{1,6}$/', $data['openlimit'])) {
            $errors['openlimit'] = get_string('scorm_open_limit_error', 'local_enrollocus');
        }
        return $errors;
    }
}
