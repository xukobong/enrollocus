<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - Moodle privacy API: what is stored about people, and how to
// export and delete it.
//
// Dashboard data belongs to a Moodle user in a course. SCORM learners have no
// Moodle account; when one of their email addresses is also that of a Moodle
// account, their SCORM records are treated as that user's, in the system
// context. If several accounts share the address, nobody can tell whose the
// records are, so they are left alone. Those, and everyone without an account,
// are served by scorm/privacy.php.

namespace local_enrollocus\privacy;

defined('MOODLE_INTERNAL') || die();

use context;
use context_course;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_enrollocus\scorm\manager;

class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    /** Dashboard tables with a row per user and course, and the export folder of each. */
    private const COURSE_TABLES = [
        'local_enrollocus_enrol'      => 'privacy:path:enrol',
        'local_enrollocus_completion' => 'privacy:path:completion',
        'local_enrollocus_activity'   => 'privacy:path:activity',
    ];

    /** Selects Moodle accounts (u) that are the only confirmed one with their address. */
    private const OWN_EMAIL = "u.email <> '' AND u.deleted = 0 AND u.confirmed = 1
        AND NOT EXISTS (SELECT 1 FROM {user} o
                         WHERE LOWER(o.email) = LOWER(u.email) AND o.id <> u.id
                           AND o.deleted = 0 AND o.confirmed = 1)";

    /** Joins SCORM learners (l) to the Moodle account (u) with their address. */
    private const SAME_EMAIL = 'LOWER(u.email) = l.email AND ' . self::OWN_EMAIL;

    public static function get_metadata(collection $collection): collection {
        $tables = [
            'local_enrollocus_enrol' => ['userid', 'courseid', 'enrolmethod', 'timeenrolled', 'status', 'timemodified'],
            'local_enrollocus_completion' => ['userid', 'courseid', 'timecompleted', 'percentcomplete',
                'activitiestotal', 'activitiesdone', 'riskscore', 'timemodified'],
            'local_enrollocus_activity' => ['userid', 'courseid', 'cmid', 'actiondate', 'viewcount', 'lastaccess'],
            'local_enrollocus_scorm' => ['createdby', 'timecreated'],
            'local_enrollocus_scorm_user' => ['packageid', 'name', 'email', 'token', 'active', 'selfenrolled',
                'heldtill', 'status', 'score', 'totaltime', 'timecreated', 'timeinvited', 'timestarted',
                'timecompleted', 'lastaccess'],
            'local_enrollocus_scorm_trk' => ['learnerid', 'scoid', 'completion', 'success', 'score', 'totaltime',
                'cmidata', 'timecreated', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $strings = [];
            foreach ($fields as $field) {
                $strings[$field] = 'privacy:metadata:field:' . $field;
            }
            $collection->add_database_table($table, $strings, 'privacy:metadata:' . $table);
        }
        $collection->add_external_location_link('scormpackage', [
            'learnerid' => 'privacy:metadata:scormpackage:learnerid',
            'name'      => 'privacy:metadata:field:name',
        ], 'privacy:metadata:scormpackage');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (array_keys(self::COURSE_TABLES) as $table) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {{$table}} t ON t.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND t.userid = :userid",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
              WHERE ctx.contextlevel = :level
                AND (EXISTS (SELECT 1 FROM {local_enrollocus_scorm} p WHERE p.createdby = :creator)
                 OR EXISTS (SELECT 1
                              FROM {local_enrollocus_scorm_user} l
                              JOIN {user} u ON " . self::SAME_EMAIL . "
                             WHERE u.id = :userid))",
            ['level' => CONTEXT_SYSTEM, 'creator' => $userid, 'userid' => $userid]);
        return $contextlist;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof context_course) {
            foreach (array_keys(self::COURSE_TABLES) as $table) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE courseid = ?",
                    [$context->instanceid]);
            }
        } else if ($context instanceof context_system) {
            $userlist->add_from_sql('createdby',
                'SELECT createdby FROM {local_enrollocus_scorm} WHERE createdby > 0', []);
            $userlist->add_from_sql('id',
                'SELECT u.id FROM {local_enrollocus_scorm_user} l JOIN {user} u ON ' . self::SAME_EMAIL, []);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_course) {
                self::export_course($context, $userid);
            } else if ($context instanceof context_system) {
                self::export_scorm($context, $userid);
            }
        }
    }

    /**
     * @param context_course $context
     * @param int $userid
     */
    private static function export_course(context_course $context, int $userid): void {
        global $DB;
        foreach (self::COURSE_TABLES as $table => $path) {
            $rows = $DB->get_records($table, ['userid' => $userid, 'courseid' => $context->instanceid], 'id ASC');
            if (!$rows) {
                continue;
            }
            $entries = [];
            foreach ($rows as $row) {
                unset($row->id, $row->userid, $row->courseid);
                foreach (['timeenrolled', 'timecompleted', 'timemodified', 'actiondate', 'lastaccess'] as $field) {
                    if (!empty($row->$field)) {
                        $row->$field = transform::datetime($row->$field);
                    }
                }
                $entries[] = $row;
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_enrollocus'), get_string($path, 'local_enrollocus')],
                (object) ['records' => $entries]);
        }
    }

    /**
     * @param context_system $context
     * @param int $userid
     */
    private static function export_scorm(context_system $context, int $userid): void {
        global $DB;
        $root = [get_string('pluginname', 'local_enrollocus'), get_string('scorm_library', 'local_enrollocus')];

        $email = self::get_email($userid);
        $courses = $email !== '' ? manager::get_personal_data($email) : [];
        if ($courses) {
            writer::with_context($context)->export_data(
                array_merge($root, [get_string('privacy:path:results', 'local_enrollocus')]),
                (object) ['courses' => $courses]);
        }

        $uploads = [];
        foreach ($DB->get_records('local_enrollocus_scorm', ['createdby' => $userid], 'id ASC') as $package) {
            $uploads[] = ['name' => $package->name, 'timecreated' => transform::datetime($package->timecreated)];
        }
        if ($uploads) {
            writer::with_context($context)->export_data(
                array_merge($root, [get_string('privacy:path:uploads', 'local_enrollocus')]),
                (object) ['packages' => $uploads]);
        }
    }

    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_course) {
            foreach (array_keys(self::COURSE_TABLES) as $table) {
                $DB->delete_records($table, ['courseid' => $context->instanceid]);
            }
        } else if ($context instanceof context_system) {
            $DB->delete_records('local_enrollocus_scorm_trk');
            $DB->delete_records('local_enrollocus_scorm_user');
            $DB->set_field('local_enrollocus_scorm', 'createdby', 0);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_for_users($context, [(int) $contextlist->get_user()->id]);
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_for_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * @param context $context
     * @param int[] $userids
     */
    private static function delete_for_users(context $context, array $userids): void {
        global $DB;
        foreach ($userids as $userid) {
            if ($context instanceof context_course) {
                foreach (array_keys(self::COURSE_TABLES) as $table) {
                    $DB->delete_records($table, ['userid' => $userid, 'courseid' => $context->instanceid]);
                }
            } else if ($context instanceof context_system) {
                $email = self::get_email((int) $userid);
                if ($email !== '') {
                    manager::delete_personal_data($email);
                }
                // The package is the site's, not the uploader's: keep it, forget who added it.
                $DB->set_field('local_enrollocus_scorm', 'createdby', 0, ['createdby' => $userid]);
            }
        }
    }

    /**
     * The address by which a Moodle user's SCORM records are found.
     *
     * @param int $userid
     * @return string Lower case; empty if the account is deleted, its address was
     *                never confirmed, or another account shares it.
     */
    private static function get_email(int $userid): string {
        global $DB;
        return \core_text::strtolower((string) $DB->get_field_sql(
            'SELECT u.email FROM {user} u WHERE u.id = ? AND ' . self::OWN_EMAIL, [$userid]));
    }
}
