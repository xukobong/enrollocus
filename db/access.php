<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [

    // Full site-wide dashboard, all courses, all cohorts.
    'local/enrollocus:viewsitewide' => [
        'riskbitmask'   => RISK_PERSONAL,
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Dashboard scoped to a single course (teachers).
    'local/enrollocus:viewcourse' => [
        'riskbitmask'   => RISK_PERSONAL,
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_COURSE,
        'archetypes'    => [
            'editingteacher' => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Dashboard scoped to a cohort/company (stakeholders who don't teach).
    'local/enrollocus:viewcohort' => [
        'riskbitmask'   => RISK_PERSONAL,
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [],
    ],

    // A learner viewing only their own progress.
    'local/enrollocus:viewown' => [
        'riskbitmask'   => RISK_PERSONAL,
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_COURSE,
        'archetypes'    => [
            'student' => CAP_ALLOW,
        ],
    ],

    // Export CSV/report data.
    'local/enrollocus:export' => [
        'riskbitmask'   => RISK_PERSONAL,
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_COURSE,
        'archetypes'    => [
            'editingteacher' => CAP_ALLOW,
            'manager'        => CAP_ALLOW,
        ],
    ],

    // Upload SCORM packages, enrol learners on them and see their results.
    // Packages run their own JavaScript on this site, hence RISK_XSS.
    'local/enrollocus:managescorm' => [
        'riskbitmask'   => RISK_XSS | RISK_PERSONAL | RISK_SPAM,
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],
];
