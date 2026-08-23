<?php
defined('MOODLE_INTERNAL') || die();

$observers = [

    [
        'eventname'   => '\core\event\user_enrolment_created',
        'callback'    => '\local_enrollocus\observer::enrolment_created',
    ],
    [
        'eventname'   => '\core\event\user_enrolment_updated',
        'callback'    => '\local_enrollocus\observer::enrolment_updated',
    ],
    [
        'eventname'   => '\core\event\user_enrolment_deleted',
        'callback'    => '\local_enrollocus\observer::enrolment_deleted',
    ],
    [
        'eventname'   => '\core\event\course_completed',
        'callback'    => '\local_enrollocus\observer::course_completed',
    ],
    [
        'eventname'   => '\core\event\course_module_completion_updated',
        'callback'    => '\local_enrollocus\observer::module_completion_updated',
    ],
    [
        'eventname'   => '\core\event\course_module_viewed',
        'callback'    => '\local_enrollocus\observer::module_viewed',
    ],
];