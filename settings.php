<?php
defined('MOODLE_INTERNAL') || die();

// SCORM managers get their library page even without site configuration rights.
if ($hassiteconfig || has_capability('local/enrollocus:managescorm', context_system::instance())) {
    // Moodle only creates the 'localplugins' branch for users with site configuration rights.
    $ADMIN->add($hassiteconfig ? 'localplugins' : 'root', new admin_category('local_enrollocus', get_string('pluginname', 'local_enrollocus')));

    $ADMIN->add(
        'local_enrollocus',
        new admin_externalpage(
            'local_enrollocus_dashboard',
            get_string('pluginname', 'local_enrollocus'),
            new moodle_url('/local/enrollocus/dashboard.php'),
            'local/enrollocus:viewsitewide'
        )
    );

    $ADMIN->add(
        'local_enrollocus',
        new admin_externalpage(
            'local_enrollocus_scorm',
            get_string('scorm_library', 'local_enrollocus'),
            new moodle_url('/local/enrollocus/scorm/index.php'),
            'local/enrollocus:managescorm'
        )
    );

    if ($hassiteconfig) {
        $settings = new admin_settingpage('local_enrollocus_settings', get_string('settings', 'core'));
        $ADMIN->add('local_enrollocus', $settings);

        $settings->add(new admin_setting_configtext(
            'local_enrollocus/pollinterval',
            get_string('settings_pollinterval', 'local_enrollocus'),
            get_string('settings_pollinterval_desc', 'local_enrollocus'),
            30,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_enrollocus/atriskdays',
            get_string('settings_atriskdays', 'local_enrollocus'),
            get_string('settings_atriskdays_desc', 'local_enrollocus'),
            14,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_enrollocus/trenddays',
            get_string('settings_trenddays', 'local_enrollocus'),
            get_string('settings_trenddays_desc', 'local_enrollocus'),
            14,
            PARAM_INT
        ));
    }
}
