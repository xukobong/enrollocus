<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - real-time enrollment/completion/telemetry dashboard.

namespace local_enrollocus;

defined('MOODLE_INTERNAL') || die();

/**
 * Shared helpers for the Enrollocus plugin.
 *
 * Risk scoring, course visibility lists and misc utilities used by the
 * scheduled task, webservices, renderer and export page so the same
 * definition can never drift apart.
 */
class helper {

    /**
     * Compute a 0-100 risk score for one enrolled learner.
     *
     * The score is deliberately explainable and made of three weighted parts:
     *   - inactivity : up to 50 points, linear ramp reaching 50 exactly at the
     *     at-risk window (e.g. 14 days with no activity).
     *   - progress   : up to 40 points, (100 - percent complete) / 100 * 40, so
     *     a learner who never started scores highest.
     *   - stale      : 10 points when the user has never actually accessed the
     *     course even though the enrolment is older than the at-risk window.
     *
     * Completed users always score 0.
     *
     * @param int $lastaccess         Unix timestamp of last activity, or 0 if never.
     * @param int $timeenrolled        Unix timestamp the user was enrolled.
     * @param float $percentcomplete    Current completion percentage (0-100).
     * @param int $atriskdays           Configured at-risk window in days.
     * @return float Risk score 0-100 (2 decimal places).
     */
    public static function risk_score(int $lastaccess, int $timeenrolled, float $percentcomplete, int $atriskdays): float {
        $pct = min(100.0, max(0.0, $percentcomplete));
        if ($pct >= 100.0) {
            return 0.0;
        }

        $atriskdays = max(1, $atriskdays);
        $now = time();
        $reference = $lastaccess > 0 ? $lastaccess : $timeenrolled;
        $inactivedays = max(0, (int) floor(($now - $reference) / DAYSECS));

        $inactivity = min(50.0, round($inactivedays / $atriskdays * 50, 2));
        $progress = (1.0 - ($pct / 100.0)) * 40.0;
        $stale = ($lastaccess <= 0 && $inactivedays >= $atriskdays) ? 10.0 : 0.0;

        return round(min(100.0, $inactivity + $progress + $stale), 2);
    }

    /**
     * Map a risk score to a low/medium/high bucket for badges and highlighting.
     *
     * @param float $score Risk score 0-100.
     * @return string 'low' | 'medium' | 'high'
     */
    public static function risk_level(float $score): string {
        if ($score >= 70) {
            return 'high';
        }
        if ($score >= 40) {
            return 'medium';
        }
        return 'low';
    }

    /**
     * Courses the current user is allowed to see on the Enrollocus dashboard.
     *
     * @param bool $sitewide True for the site-wide (admin) scope, false for a
     *                       teacher's own course list.
     * @param int $limit     Maximum number of courses returned.
     * @return array Course records keyed by id, each with id/fullname/shortname.
     */
    public static function get_visible_courses(bool $sitewide, int $limit = 200): array {
        global $DB;

        if ($sitewide) {
            $courses = $DB->get_records(
                'course',
                ['visible' => 1],
                'fullname ASC',
                'id, fullname, shortname',
                0,
                $limit
            );
            unset($courses[SITEID]);
            return $courses;
        }

        $courses = \enrol_get_my_courses('id, fullname, shortname', 'fullname ASC', $limit, false);
        $out = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            if (has_capability('local/enrollocus:viewcourse', $context)) {
                $out[$course->id] = $course;
            }
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}