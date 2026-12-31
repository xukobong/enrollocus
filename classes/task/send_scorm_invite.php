<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - email a SCORM learner their personal link.

namespace local_enrollocus\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Queued once per learner, so a failed send is retried by itself.
 */
class send_scorm_invite extends \core\task\adhoc_task {

    public function execute(): void {
        global $DB, $SITE;

        $learner = $DB->get_record('local_enrollocus_scorm_user', [
            'id' => $this->get_custom_data()->learnerid, 'active' => 1,
        ]);
        if (!$learner) {
            return; // Removed or switched off since it was queued.
        }
        $package = $DB->get_record('local_enrollocus_scorm', ['id' => $learner->packageid], '*', MUST_EXIST);

        // Learners have no Moodle account, so build the recipient by hand.
        $noreply = \core_user::get_noreply_user();
        $recipient = clone $noreply;
        $recipient->email = $learner->email;
        $recipient->firstname = $learner->name;
        $recipient->lastname = '';
        $recipient->mailformat = 1;
        $recipient->emailstop = 0;

        $a = (object) [
            'name'   => $learner->name,
            'course' => $package->name,
            'link'   => \local_enrollocus\scorm\manager::get_link($learner)->out(false),
            'site'   => format_string($SITE->fullname),
        ];
        $text = get_string('scorm_invite_body', 'local_enrollocus', $a);
        if ($package->openlimit && $learner->heldtill > time()) {
            $text .= "\n\n" . get_string('scorm_invite_hold', 'local_enrollocus');
        }
        $html = str_replace(s($a->link), \html_writer::link($a->link, s($a->link)), nl2br(s($text)));
        $sent = email_to_user($recipient, $noreply,
            get_string('scorm_invite_subject', 'local_enrollocus', $a), $text, $html);
        if (!$sent) {
            throw new \moodle_exception('scorm_error_email', 'local_enrollocus');
        }
        $DB->set_field('local_enrollocus_scorm_user', 'timeinvited', time(), ['id' => $learner->id]);
    }
}
