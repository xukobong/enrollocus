<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - renderer for the dashboard page.

namespace local_enrollocus\output;

defined('MOODLE_INTERNAL') || die();

/**
 * Renders the Enrollocus dashboard.
 *
 * Summary cards are painted server-side straight from the precomputed
 * stats_daily table (cheap, already aggregated - no webservice round-trip for
 * the initial paint). The course selector, charts, course overview table and
 * drill-down tables below are wired up by the AMD module.
 */
class renderer extends \plugin_renderer_base {

    /**
     * Renders the dashboard body.
     *
     * @param int $courseid Course id, or 0 for the site-wide view.
     * @param \stdClass|null $course The course being viewed, if any.
     * @return string Rendered HTML.
     */
    public function render_dashboard(int $courseid = 0, ?\stdClass $course = null): string {
        $hascourse = $courseid > 0;

        $atriskdays = (int) get_config('local_enrollocus', 'atriskdays');
        if ($atriskdays <= 0) {
            $atriskdays = 14;
        }

        $exportavailable = false;
        if ($hascourse) {
            $context = \context_course::instance($courseid);
            $exportavailable = has_capability('local/enrollocus:export', $context);
        } else {
            $context = \context_system::instance();
            $exportavailable = has_capability('local/enrollocus:export', $context);
        }

        // Server-rendered course selector options (capped to stay light).
        $selected = $courseid;
        $visiblecourses = \local_enrollocus\helper::get_visible_courses(!$hascourse);
        $courseselect = [];
        foreach ($visiblecourses as $vc) {
            $courseselect[] = [
                'id'       => (int) $vc->id,
                'fullname' => $vc->fullname,
                'shortname' => $vc->shortname,
                'selected' => (int) $vc->id === $selected,
            ];
        }

        return $this->render_from_template('local_enrollocus/dashboard', [
            'courseid'          => $courseid,
            'hascourse'         => $hascourse,
            'coursename'        => $course ? $course->fullname : '',
            'canviewsitewide'   => has_capability('local/enrollocus:viewsitewide', \context_system::instance()),
            'scormurl'          => !$hascourse && has_capability('local/enrollocus:managescorm', \context_system::instance())
                ? (new \moodle_url('/local/enrollocus/scorm/index.php'))->out(false) : null,
            'sesskey'           => sesskey(),
            'atriskdays'        => $atriskdays,
            'trenddays'         => $this->get_trenddays(),
            'exportavailable'   => $exportavailable,
            'summary'           => $this->get_summary($courseid),
            'filterplaceholder' => get_string('filter_placeholder', 'local_enrollocus'),
            'availablecourses'  => $courseselect,
            'charttrendlabel'   => get_string('chart_trend', 'local_enrollocus'),
            'chartstatuslabel'  => get_string($hascourse ? 'chart_status' : 'chart_coursehealth', 'local_enrollocus'),
        ]);
    }

    /**
     * Trend window in days, clamped to what the chart webservice accepts.
     *
     * @return int
     */
    private function get_trenddays(): int {
        $trenddays = (int) get_config('local_enrollocus', 'trenddays');
        return max(7, min($trenddays > 0 ? $trenddays : 14, 90));
    }

    /**
     * Aggregates today's stats_daily rows into the five summary cards.
     *
     * Site-wide, rows are summed across courses; per-course, a single row is
     * used. Avg completion is a weighted average (weighted by enrolment) so
     * summing courses never distorts the site-wide figure.
     *
     * @param int $courseid Course id, or 0 for the site-wide view.
     * @return array[] Summary card data: key/label/value/extraclass per card.
     */
    private function get_summary(int $courseid): array {
        global $DB;

        $today = strtotime('today midnight');
        $conditions = ['statdate' => $today];
        if ($courseid > 0) {
            $conditions['courseid'] = $courseid;
        }
        $rows = $DB->get_records('local_enrollocus_stats_daily', $conditions);

        $totals = [
            'enrolled'  => 0,
            'completed' => 0,
            'active'    => 0,
            'atrisk'    => 0,
            'avgsum'    => 0.0,
            'avgweight' => 0,
        ];

        foreach ($rows as $row) {
            $totals['enrolled']  += (int) $row->enrolledcount;
            $totals['completed'] += (int) $row->completedcount;
            $totals['active']    += (int) $row->activelearners;
            $totals['atrisk']    += (int) $row->atriskcount;
            $totals['avgsum']    += (float) $row->avgcompletionpct * (int) $row->enrolledcount;
            $totals['avgweight'] += (int) $row->enrolledcount;
        }

        $avg = $totals['avgweight'] > 0 ? $totals['avgsum'] / $totals['avgweight'] : 0.0;

        return [
            [
                'key'        => 'enrolledcount',
                'label'      => get_string('summary_enrolled', 'local_enrollocus'),
                'value'      => $totals['enrolled'],
                'extraclass' => '',
            ],
            [
                'key'        => 'completedcount',
                'label'      => get_string('summary_completed', 'local_enrollocus'),
                'value'      => $totals['completed'],
                'extraclass' => '',
            ],
            [
                'key'        => 'activelearners',
                'label'      => get_string('summary_activelearners', 'local_enrollocus'),
                'value'      => $totals['active'],
                'extraclass' => '',
            ],
            [
                'key'        => 'atriskcount',
                'label'      => get_string('summary_atrisk', 'local_enrollocus'),
                'value'      => $totals['atrisk'],
                'extraclass' => $totals['atrisk'] > 0 ? 'text-danger' : '',
            ],
            [
                'key'        => 'avgcompletionpct',
                'label'      => get_string('summary_avgcompletion', 'local_enrollocus'),
                'value'      => number_format($avg, 1) . '%',
                'extraclass' => '',
            ],
        ];
    }
}