<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category('local_enrollocus', get_string('pluginname', 'local_enrollocus')));

    $ADMIN->add(
        'local_enrollocus',
        new admin_externalpage(
            'local_enrollocus_dashboard',
            get_string('pluginname', 'local_enrollocus'),
            new moodle_url('/local/enrollocus/dashboard.php'),
            'local/enrollocus:viewsitewide'
        )
    );

    $settings = new admin_settingpage('local_enrollocus_settings', get_string('settings', 'core'));
    $ADMIN->add('local_enrollocus', $settings);

    $settings->add(new admin_setting_configtext(
        'local_enrollocus/pollinterval',
        'Dashboard poll interval (seconds)',
        'How often the live dashboard refetches data from the server.',
        30,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'local_enrollocus/atriskdays',
        'At-risk threshold (days)',
        'Enrolled, incomplete learners with no activity for this many days are flagged at-risk.',
        14,
        PARAM_INT
    ));
}