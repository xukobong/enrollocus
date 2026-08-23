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
 * stats_daily table (cheap, already aggregated — no webservice round-trip
 * for the initial paint). The drill-down tables below them are empty shells
 * that the AMD module fills via the webservices.
 */
class renderer extends \plugin_renderer_base {

    /**
     * Renders the dashboard body.
     *
     * @param int $courseid Course id, or 0 for the site-wide view.
     * @return string Rendered HTML.
     */
    public function render_dashboard(int $courseid = 0): string {
        return $this->render_from_template('local_enrollocus/dashboard', [
            'courseid'          => $courseid,
            'hascourse'         => $courseid > 0,
            'summary'           => $this->get_summary($courseid),
            'filterplaceholder' => get_string('filter_placeholder', 'local_enrollocus'),
        ]);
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
            $totals['enrolled']  += $row->enrolledcount;
            $totals['completed'] += $row->completedcount;
            $totals['active']    += $row->activelearners;
            $totals['atrisk']    += $row->atriskcount;
            $totals['avgsum']    += $row->avgcompletionpct * $row->enrolledcount;
            $totals['avgweight'] += $row->enrolledcount;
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