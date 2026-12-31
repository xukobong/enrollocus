<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - real-time enrollment/completion/telemetry dashboard.
// Upgrade steps for local_enrollocus.

defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade the plugin schema.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool Always true when the upgrade succeeded.
 */
function xmldb_local_enrollocus_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026082700) {
        // 0.3.0 - risk scores + trend deltas + completion tracking flag.

        $table = new xmldb_table('local_enrollocus_stats_daily');

        // New enrolments added during that day (delta, not snapshot).
        $field = new xmldb_field('newenrolments');
        $field->set_type(XMLDB_TYPE_INTEGER);
        $field->set_length(10);
        $field->set_notnull(true);
        $field->set_default('0');
        $dbman->add_field($table, $field);

        // Whether the course has activity completion tracking enabled.
        $field = new xmldb_field('completiontracking');
        $field->set_type(XMLDB_TYPE_INTEGER);
        $field->set_length(10);
        $field->set_notnull(true);
        $field->set_default('0');
        $dbman->add_field($table, $field);

        // Average of the enrolled learners' 0-100 risk scores.
        $field = new xmldb_field('avgriskscore');
        $field->set_type(XMLDB_TYPE_NUMBER);
        $field->set_length(5);
        $field->set_decimals(2);
        $field->set_notnull(true);
        $field->set_default('0');
        $dbman->add_field($table, $field);

        // Faster per-day activity trend lookups.
        $table = new xmldb_table('local_enrollocus_activity');
        $index = new xmldb_index('courseid_lastaccess');
        $index->set_fields(['courseid', 'lastaccess']);
        $dbman->add_index($table, $index);

        // Per-user risk score so drill-down tables never aggregate live.
        $table = new xmldb_table('local_enrollocus_completion');
        $field = new xmldb_field('riskscore');
        $field->set_type(XMLDB_TYPE_NUMBER);
        $field->set_length(5);
        $field->set_decimals(2);
        $field->set_notnull(true);
        $field->set_default('0');
        $dbman->add_field($table, $field);

        upgrade_plugin_savepoint(true, 2026082700, 'local', 'enrollocus');
    }

    if ($oldversion < 2026123100) {
        // 0.4.0 - SCORM library, learners and tracking.
        $installxml = __DIR__ . '/install.xml';
        foreach (['scorm', 'scorm_sco', 'scorm_user', 'scorm_trk'] as $name) {
            if (!$dbman->table_exists('local_enrollocus_' . $name)) {
                $dbman->install_one_table_from_xmldb_file($installxml, 'local_enrollocus_' . $name);
            }
        }

        upgrade_plugin_savepoint(true, 2026123100, 'local', 'enrollocus');
    }

    return true;
}