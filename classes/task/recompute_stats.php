<?php
namespace local_enrollocus\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Runs every 15 min via cron. Rolls per-course enrollment/completion/activity
 * rows into local_enrollocus_stats_daily so the dashboard reads one small
 * precomputed row per course per day instead of aggregating live.
 */
class recompute_stats extends \core\task\scheduled_task {

    /** Days of inactivity before an enrolled-but-not-completed learner is flagged at-risk. */
    const AT_RISK_DAYS = 14;

    public function get_name(): string {
        return get_string('task_recompute_stats', 'local_enrollocus');
    }

    public function execute(): void {
        global $DB;

        $today = strtotime('today midnight');
        $atriskcutoff = time() - (self::AT_RISK_DAYS * DAYSECS);

        $courseids = $DB->get_fieldset_sql(
            "SELECT DISTINCT courseid FROM {local_enrollocus_enrol}"
        );

        foreach ($courseids as $courseid) {

            $enrolledcount = $DB->count_records('local_enrollocus_enrol', [
                'courseid' => $courseid, 'status' => 'active',
            ]);

            $completedcount = $DB->count_records_select(
                'local_enrollocus_completion',
                'courseid = ? AND timecompleted IS NOT NULL',
                [$courseid]
            );

            $avgpct = $DB->get_field_sql(
                'SELECT AVG(percentcomplete) FROM {local_enrollocus_completion} WHERE courseid = ?',
                [$courseid]
            ) ?: 0;

            $activelearners = $DB->count_records_select(
                'local_enrollocus_activity',
                'courseid = ? AND lastaccess >= ?',
                [$courseid, $today - (7 * DAYSECS)]
            );

            // At-risk: enrolled, not completed, no activity in AT_RISK_DAYS.
            $atriskcount = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT e.userid)
                   FROM {local_enrollocus_enrol} e
              LEFT JOIN {local_enrollocus_completion} c
                     ON c.userid = e.userid AND c.courseid = e.courseid
              LEFT JOIN (
                        SELECT userid, MAX(lastaccess) AS lastaccess
                          FROM {local_enrollocus_activity}
                         WHERE courseid = ?
                      GROUP BY userid
                     ) a ON a.userid = e.userid
                  WHERE e.courseid = ?
                    AND e.status = 'active'
                    AND (c.timecompleted IS NULL)
                    AND (a.lastaccess IS NULL OR a.lastaccess < ?)",
                [$courseid, $courseid, $atriskcutoff]
            );

            $existing = $DB->get_record('local_enrollocus_stats_daily', [
                'courseid' => $courseid, 'statdate' => $today,
            ]);

            $record = (object) [
                'courseid'         => $courseid,
                'statdate'         => $today,
                'enrolledcount'    => $enrolledcount,
                'completedcount'   => $completedcount,
                'activelearners'   => $activelearners,
                'avgcompletionpct' => round($avgpct, 2),
                'atriskcount'      => $atriskcount,
            ];

            if ($existing) {
                $record->id = $existing->id;
                $DB->update_record('local_enrollocus_stats_daily', $record);
            } else {
                $DB->insert_record('local_enrollocus_stats_daily', $record);
            }
        }

        mtrace('local_enrollocus: recomputed stats for ' . count($courseids) . ' course(s)');
    }
}