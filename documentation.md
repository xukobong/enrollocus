# Enrollocus — Documentation

**Real-time enrollment, completion and engagement telemetry for Moodle.**

| | |
|---|---|
| **Component** | `local_enrollocus` |
| **Version** | 2026082700 (v0.3.0) |
| **Requires** | Moodle 4.0+ (`2022041900`) |
| **Maturity** | BETA |
| **Type** | Local plugin (`local/`) |
| **License** | GPL-3.0-or-later |

Enrollocus answers three questions for course managers, teachers and site
administrators without touching the raw logstore:

1. **Who is enrolled, and how did they get there?**
2. **How far along is each learner, and who finished?**
3. **Who is silently falling behind — and by how much?**

It presents this as a live dashboard (summary cards, charts, drill-down
roster tables, CSV exports) backed by precomputed snapshot tables so the
dashboard stays fast on any site size.

---

## Table of contents

1. [Key features](#1-key-features)
2. [Architecture & design philosophy](#2-architecture--design-philosophy)
3. [Installation](#3-installation)
4. [Configuration](#4-configuration)
5. [Usage](#5-usage)
6. [Roles & capabilities](#6-roles--capabilities)
7. [The risk model](#7-the-risk-model)
8. [Data capture — event observers](#8-data-capture--event-observers)
9. [The recompute task](#9-the-recompute-task)
10. [Serving data — the three webservices](#10-serving-data--the-three-webservices)
11. [The frontend](#11-the-frontend)
12. [Database schema reference](#12-database-schema-reference)
13. [Maintenance, privacy and data lifecycle](#13-maintenance-privacy-and-data-lifecycle)
14. [Deploying to a live site](#14-deploying-to-a-live-site)
15. [Local preview environment](#15-local-preview-environment)
16. [Developer guide](#16-developer-guide)
17. [Troubleshooting](#17-troubleshooting)
18. [Version history](#18-version-history)
19. [SCORM library](#19-scorm-library)

---

## 1. Key features

### Summary cards
Server-rendered at page load from today's `stats_daily` rows — no webservice
round-trip needed for the initial paint. Seven cards, refreshed by JS polling:

| Card | Meaning |
|---|---|
| **Enrolled** | Active enrolments in scope |
| **Completed** | Learners with a recorded completion |
| **Active learners** | Distinct learners with activity in the last 7 days |
| **At-risk** | Enrolled, incomplete, inactive for the configured window (turns red when > 0) |
| **Average completion** | Weighted by enrolment so multi-course sums stay honest |
| **Risk score** | Average 0–100 risk score of enrolled learners |
| **New today** | New enrolments added today (a *delta*, not a snapshot) |

### Charts
Built with Moodle core's chart classes (`core/chart_line`, `core/chart_bar`,
`core/chart_pie`, rendered by `core/chart_output` on Chart.js):

- **Activity trend** (both views) — three series over the configured window
  (7–90 days): new enrolments, distinct active learners, new completions.
- **Completion status** (course view) — doughnut splitting learners into
  *Completed / In progress / Not started*.
- **Course health** (site-wide view) — bar chart of enrolled vs at-risk for
  the ten largest courses.

Charts degrade gracefully: no data yet, a missing chart module or a rendering
failure all collapse that one card into a text note while the rest of the
dashboard keeps working.

### Site-wide course overview
A sortable, searchable table of every course the viewer may access —
enrolments, completions, average completion, active learners, at-risk count,
average risk score and new enrolments today. Rows link into the per-course
drill-down. Courses without activity-completion tracking are annotated.

### Per-course drill-down
Two server-paginated tables (50 rows per page, up to 500 on request):

- **Enrolments** — user, enrolment method, enrolled-on date, status badge
  (active/suspended/expired), last access, risk badge.
- **Completions** — user, completion %, completed-on date, activities done
  vs total, last access, risk badge; completed learners get a check mark.

Both support live name search (debounced 300 ms), sorting by name or risk
score, and at-risk row highlighting.

### Live polling
The dashboard polls its webservices on an admin-configured interval
(default 30 s) and repaints only what changed — chart updates are skipped
entirely when the fetched payload signature is unchanged.

### Exports
Every dataset is downloadable as **CSV, Excel, JSON, HTML or ODS** via
Moodle's core dataformat writer — see [Exports](#13-exports).

## 2. Architecture & design philosophy

Enrollocus is built around one central decision: **never aggregate the live
logstore on a page load.**

### The snapshot pattern

```
                       ┌──────────────────────────────┐
   Moodle events ──────►  Event observers (observer.php) │
                       │  cheap, small row writes       │
                       └──────────┬───────────────────┘
                                  ▼
   ┌──────────────────────────────────────────────────────────┐
   │  local_enrollocus_enrol        (enrolment snapshot)      │
   │  local_enrollocus_completion   (per-user progress)       │
   │  local_enrollocus_activity     (per-user per-day rollup) │
   └────────────────────────────┬─────────────────────────────┘
                                ▼
                       ┌───────────────────────────────┐
   Every 15 minutes ───►  Task recompute_stats           │
                       │  daily rollups + risk scores    │
                       └──────────┬────────────────────┘
                                  ▼
                       local_enrollocus_stats_daily
                                  ▼
        ┌─────────────────────────┼─────────────────────────┐
        ▼                         ▼                         ▼
  dashboard.php             Web services              export.php
  (server-painted cards)    (JS polling: summary,     (CSV/Excel/JSON/
                             detail, charts)           HTML/ODS)
```

**Why this way:**

- **Observers only write tiny rows.** An enrolment change is one upsert; a
  module view is one counter increment. Nothing heavy ever runs inside a
  request that a student is waiting on.
- **The scheduled task owns everything expensive** — roster aggregation,
  risk scoring, completion-tracking detection and daily rollups.
- **Every read path** (renderer, webservices, export) reads only the
  snapshot tables, so a dashboard view is a handful of indexed queries no
  matter how large the site is.

### Component map

| Path | Responsibility |
|---|---|
| `dashboard.php` | Page entry point; capability checks; boots the AMD module |
| `export.php` | Report downloads (sesskey-guarded) |
| `lib.php` | Course navigation hook (`extend_navigation_course`) |
| `settings.php` | Admin settings page + dashboard link in the site menu |
| `classes/helper.php` | Shared risk scoring, risk levels, visible-course lists |
| `classes/observer.php` | Event handlers keeping snapshot tables in sync |
| `classes/task/recompute_stats.php` | Scheduled aggregation task |
| `classes/external/get_dashboard_data.php` | WS: summary + per-course stats |
| `classes/external/get_course_detail.php` | WS: paginated roster tables |
| `classes/external/get_chart_data.php` | WS: chart datasets |
| `classes/output/renderer.php` | Server-side render of the dashboard shell |
| `templates/dashboard.mustache` | Page body template |
| `amd/src/dashboard.js` | Dashboard controller (polling, tables, charts) |
| `styles.css` | Card, badge, chart and row-tint styles |
| `db/*` | Schema, capabilities, events, services, task schedule, upgrades |
| `lang/en/local_enrollocus.php` | English language pack |
| `preview/*` | Docker/XAMPP local preview toolchain |

## 3. Installation

### Requirements

- Moodle 4.0 or newer.
- A working cron (CLI cron, or any of the packaged cron runners) — the
  dashboard's numbers are computed by the scheduled task, so cron must run.
- Activity completion tracking on the courses you want progress data for
  (the dashboard works without it, but completion/progress stays at 0 and
  such courses are annotated *tracking off*).

### Steps

1. Copy the plugin folder so the path is
   `{your-moodle}/local/enrollocus/dashboard.php` (folder named `enrollocus`).
2. Log in as an administrator and visit **Site administration →
   Notifications**. Moodle will install the plugin: it creates the four
   tables, registers the observers, the scheduled task and the AJAX services.
3. Run **cron** once (or wait for the */15 tick) so today's
   `stats_daily` rows exist and the summary cards populate.
4. Open **Site administration → Plugins → Local plugins → Enrollocus** —
   the site-wide dashboard is linked from the admin menu, or go directly to
   `/local/enrollocus/dashboard.php`.

### Upgrade

Bump `version.php` and re-visit **Notifications**; `db/upgrade.php` applies
the schema changes with a savepoint per version. Upgrading from 0.2.x to
0.3.0 adds the risk-score / trend-delta / tracking-flag columns
(see [Version history](#18-version-history)).

### Uninstall

Uninstall through **Site administration → Plugins → Manage local plugins**.
Moodle drops the four `local_enrollocus_*` tables automatically via the
standard uninstall path; no manual cleanup is required.

---

## 4. Configuration

**Site administration → Plugins → Local plugins → Enrollocus → Settings**

| Setting | Default | Range | What it does |
|---|---|---|---|
| Dashboard poll interval (seconds) | `30` | ≥ 10 (JS clamps) | How often the open dashboard refetches summary, table and chart data. |
| At-risk threshold (days) | `14` | ≥ 1 | Enrolled + incomplete learners with no activity for this many days are flagged at-risk. Also anchors the 0–100 risk score ramp (see [risk model](#7-the-risk-model)). |
| Trend chart window (days) | `14` | 7–90 | How much history the activity-trend chart covers. |

Notes:

- The trend window is clamped to 7–90 both server-side (the chart webservice)
  and client-side (the AMD module), so a mis-typed setting can't request a
  year of history.
- Changing **at-risk days** changes both the flag and the risk scores at the
  next task run — no data migration needed, scores are always recomputed.
- The scheduled task runs every 15 minutes (`db/tasks.php`). Adjust the
  schedule under **Site administration → Server → Scheduled tasks →
  Recompute Enrollocus dashboard stats**.

## 5. Usage

### Two views, one page

`dashboard.php` serves two scopes chosen by the `courseid` URL parameter:

| URL | Scope | Required capability | Content |
|---|---|---|---|
| `dashboard.php` | Site-wide | `local/enrollocus:viewsitewide` | Summary cards, trend chart, course-health chart, course overview table, summary export |
| `dashboard.php?courseid=N` | One course | `local/enrollocus:viewcourse` | Summary cards, trend chart, completion-status doughnut, enrolments & completions drill-down tables, three exports |

The course selector at the top jumps between scopes. Site-wide users get
every visible course; a teacher gets their own courses (filtered by the
course-level capability) and the *Site-wide* option only when they hold
`viewsitewide`.

### Getting there

- Direct URL: `/local/enrollocus/dashboard.php`.
- Site menu: *Site administration → Plugins → Local plugins → Enrollocus*
  (requires `viewsitewide`).
- Inside any course: teachers with `viewcourse` see an **Enrollocus** item in
  the course secondary navigation (`lib.php` hook, report icon), landing on
  that course's drill-down.

### Reading the dashboard

- **At-risk highlighting** — drill-down rows flagged at-risk get a red tint;
  the risk badge is coloured high/medium/low.
- **Tracking off** — courses without activity-completion tracking show a
  muted *tracking off* note next to the course name in the overview table.
- **Last updated** — a live ticker under the cards shows how long ago the
  data was read; it resets on every poll that returns fresh numbers.
- **Empty charts** — with no data yet, cards show a note explaining charts
  need a few days of task history.

### Working with the drill-down tables

- **Search** — type in the filter box; the name search hits first and last
  name server-side (both tables, one debounced request).
- **Sort** — choose *Name* or *Risk score* from the dropdown.
- **Paginate** — use the ‹ › buttons in each card header; page state is kept
  across polls and clamped when the row count shrinks.

### Exporting

Use the export buttons above the tables (course view) or on the overview
card (site-wide):

| Button | Scope | Data |
|---|---|---|
| Export enrolments | course | Full roster with method, dates, status, last access, risk, progress |
| Export completions | course | Per-learner completion %, dates, activities, last access, risk |
| Export summary | both | One row per course (or the single course): counts, averages, tracking flag |

All three honour the current search-free full dataset (exports ignore the
UI's live filter but always respect capability checks) — details in
[§11 The frontend](#11-the-frontend).

---

## 6. Roles & capabilities

| Capability | Context | Default archetypes | Controls |
|---|---|---|---|
| `local/enrollocus:viewsitewide` | System | Manager | Site-wide dashboard, site charts, site summary export |
| `local/enrollocus:viewcourse` | Course | editingteacher, teacher, manager | Course dashboard, drill-down tables, course charts, course trend |
| `local/enrollocus:viewcohort` | System | *(none — grant manually)* | Reserved for cohort/company-scoped stakeholders |
| `local/enrollocus:viewown` | Course | student | Reserved for a learner's own progress view |
| `local/enrollocus:export` | Course | editingteacher, manager | Export buttons and `export.php` downloads |
| `local/enrollocus:managescorm` | System | Manager | Upload SCORM packages, enrol learners, see their results |

Permission model:

- **Webservices re-check capabilities on every call** — the AJAX endpoints
  validate context and capability server-side; the JS is convenience only.
- The site-wide view additionally requires `export` at system context for
  the export button; a teacher exporting from a course needs `export` in
  that course.
- `viewcohort` and `viewown` ship without archetype grants so they can be
  scoped deliberately (e.g. a client L&D manager role) without changing
  default behaviour.

## 7. The risk model

One formula, defined once in `classes/helper.php::risk_score()`, is used by
the scheduled task, the drill-down webservices and the exports — it can never
drift between views. The score is deliberately explainable: three weighted
parts, all driven by the admin-configured at-risk window.

### Formula

```
risk = 0                                   if percentcomplete >= 100
risk = inactivity + progress + stale       otherwise (capped at 100)

inactivity = min(50, inactive_days / atrisk_days × 50)
progress   = (1 − percentcomplete / 100) × 40
stale      = 10  if never accessed AND inactive_days >= atrisk_days, else 0
```

Where `inactive_days` counts from the last recorded activity, or from the
enrolment date if the learner has *never* accessed the course.

Worked examples (14-day window):

| Learner | Inactivity | Progress | Stale | Score | Level |
|---|---|---|---|---|---|
| Active yesterday, 50% complete | ~4 | 20 | 0 | **24** | low |
| 7 days inactive, 0% complete | 25 | 40 | 0 | **65** | medium |
| 14+ days inactive, 0% complete | 50 | 40 | 0 | **90** | high |
| Never accessed, enrolled 20 days ago | 50 | 40 | 10 | **100** | high |
| Completed last week | — | — | — | **0** | low |

### Buckets

| Level | Range | Badge colour |
|---|---|---|
| Low | 0–39 | green |
| Medium | 40–69 | amber |
| High | 70–100 | red |

### At-risk flag (separate from the score)

A learner is **flagged at-risk** when *all* of these hold:

- enrolment status is `active`,
- no recorded course completion (`timecompleted` is null),
- no activity in the course for at least the at-risk window (or no activity
  ever).

The flag drives the red row tint, the at-risk counters and the at-risk bars
in the course-health chart. The score is the *sort/rank* view of the same
signal — sorting a roster by risk score surfaces the highest risk first.

---

## 8. Data capture — event observers

Registered in `db/events.php`, implemented in `classes/observer.php`. All
handlers are idempotent upserts — safe under event replays.

| Event | Handler behaviour |
|---|---|
| `user_enrolment_created` | Upserts a row in `local_enrollocus_enrol`: method (from the `enrol` instance), time enrolled (`timestart` or event time), status `active`/`suspended`. |
| `user_enrolment_updated` | Updates the snapshot's status (`active` when Moodle status = 0, otherwise `suspended`). |
| `user_enrolment_deleted` | Marks the snapshot `expired` (row is kept — history is preserved). |
| `course_completed` | Sets `timecompleted`, `percentcomplete = 100`, `riskscore = 0` on the user's completion snapshot (created if absent). |
| `course_module_completion_updated` | Recounts the course's tracked activities: `activitiestotal`, `activitiesdone`, `percentcomplete = done/total × 100`. Skipped when the course has completion tracking disabled. |
| `course_module_viewed` | Increments the per-user per-day (`actiondate` = midnight) view counter in `local_enrollocus_activity` and stamps `lastaccess`. Guest/anonymous views are ignored. |

Deliberate omissions: observers never aggregate, never join the logstore and
never compute risk — that is the task's job (next section).

## 9. The recompute task

`classes\task\recompute_stats`, registered in `db/tasks.php` to run every
15 minutes (`*/15`). Also runnable manually from *Site administration →
Server → Scheduled tasks*, or via CLI:

```bash
php admin/cli/schedule_task.php --execute='\local_enrollocus\task\recompute_stats'
```

### What each run does

1. **Discover courses** — all courses referenced by any snapshot table, plus
   the currently-tracked set, so a course disappears from the dashboard only
   when it has no data anywhere.
2. **Per course, recompute today's rollup row** in `local_enrollocus_stats_daily`:
   - `enrolledcount` — active enrolment snapshots,
   - `newenrolments` — enrolments whose `timeenrolled` falls on today
     (a *delta*, not a snapshot),
   - `completedcount` — completion snapshots with `timecompleted` set,
   - `avgcompletionpct` — plain mean of `percentcomplete`,
   - `activelearners` — `COUNT(DISTINCT userid)` with activity in the last
     7 days,
   - `atriskcount` + per-user risk scores written back to
     `local_enrollocus_completion.riskscore` (so drill-down reads never
     re-aggregate),
   - `avgriskscore` — mean of enrolled learners' scores,
   - `completiontracking` — whether the course has activity completion
     enabled (feeds the "tracking off" note in the course table).
3. **Keep history rows stable** — earlier `statdate` rows are only backfilled
   for fields that are cheap and safe to derive from retained snapshots
   (`newenrolments` deltas), never rewritten wholesale.
4. **Respect the trend window** — rows older than `trenddays + buffer` are
   left in place (pruning is intentionally not automatic; see §13).

### Cost profile

The heavy query per course is one join over enrol × completion × (per-user
max lastaccess subquery). With the indexes in `install.xml`
(`userid, courseid` unique keys, `courseid_lastaccess`) this stays fast for
rosters in the thousands. Everything else is indexed counts.

### Fresh data without waiting

Because polls (§10) read the same snapshot tables the observers write, the
"Enrolled / Completed / Active" counters move within seconds of real events;
the task's job is the *daily-shaped history and risk pass*, not liveness. For
backfill after install, run the task once manually (§14).

---

## 10. Serving data — the three webservices

All are `ajax = true` external functions in `db/services.php`, require
`sesskey` (added automatically by `core/ajax`), and enforce capabilities per
course context.

### `local_enrollocus_get_dashboard_data`

- Args: `courseid` (0 = site-wide).
- Capability: `viewsitewide` (site-wide) or `viewcourse` (per course).
- Returns:
  - `summary` — enrolled / completed / active / atrisk / avgcompletionpct /
    avgriskscore / newenrolments — site-wide values are the weighted aggregate
    over visible courses,
  - `courses` — one row per course for the overview table: counts, average
    completion, risk, new-today, `completiontracking`,
  - `availablecourses` — ids/names the current user may switch between
    (drives the course selector),
  - `generated` — server timestamp used by the "last updated" ticker.

### `local_enrollocus_get_course_detail`

- Args: `courseid`, `limit` (≤ 500, default 50), `offset`, `search`
  (first/last name substring), `orderby` (`name` | `riskscore`).
- Capability: `viewcourse` (teachers/managers).
- Returns two independently paginated sets:
  - `enrolments` — fullname, method, enrolled-on, status badge, last access,
    days inactive, at-risk flag, risk score, current progress,
  - `completions` — fullname, percent, completed-on, activities done/total,
    at-risk flag, risk score, last access.

Server-side search + paging means a 5,000-learner roster costs the same as a
50-row page — no roster is ever shipped whole to the browser.

### `local_enrollocus_get_chart_data`

- Args: `courseid`, `days` (7–90, clamped).
- Capability: `viewsitewide` or `viewcourse`.
- Returns:
  - `labels` — day labels for the trend window,
  - `newenrolments` / `active` / `completions` — aligned series,
  - `buckets` — course-view doughnut: completed / in progress / not started,
  - `courses` — site-wide top courses for the health bar chart.

All three are pure readers of the snapshot tables; none query the Moodle
logstore at request time.

## 11. The frontend

### Page bootstrap — `dashboard.php`

A thin entry script: requires Moodle, resolves the course id from
`?courseid=`, enforces capability (`viewsitewide` for the site-wide view,
`viewcourse` inside a course), sets up navigation + breadcrumb, renders the
mustache template through the plugin renderer, and boots the AMD module:

```php
$PAGE->requires->js_call_amd('local_enrollocus/dashboard', 'init',
    [$courseid, $pollinterval, $trenddays, sesskey()]);
```

- Non-privileged users get a clean notice instead of the dashboard.
- The renderer (`classes/output/renderer.php`) prepares every template
  variable server-side: summary card values, course name, chart labels,
  export-button visibility (`exportavailable`), the at-risk legend with the
  configured window, and whether the user may view site-wide.

### Template — `templates/dashboard.mustache`

One page body with two structural regions:

- `{{^hascourse}}` — site-wide region: course-overview card (sortable
  headers with `data-sortkey` attributes) + summary export button.
- `{{#hascourse}}` — course region: export button group, search + sort-by
  toolbar, enrolments/completions tables (bodies empty server-side, filled
  by JS), per-table pager and status footers.

Shared by both: course selector, summary cards (each with a stable
`enrollocus-card-*` id the JS paints into), last-updated ticker, the two
chart cards each containing a `<canvas>` and a hidden `.enrollocus-chart-fallback`
note.

All user-facing text goes through `{{#str}}` helpers — no hardcoded strings
in markup.

### AMD module — `amd/src/dashboard.js`

Single controller, built as ES modules with Moodle's `define(['jquery', ...])`
shim compiled by `build-amd.mjs` into `amd/build/dashboard.js` (+ `.min.js`).

Responsibilities:

1. **Polling loop** — every `pollinterval` seconds (min 10, default 30) refetch
   summary + charts, and the detail tables when a course is selected. A
   JSON *signature* of each chart payload prevents pointless repaints; the
   "last updated" ticker is a 1-second interval against the server timestamp.
2. **Summary + course table** — paints cards, then renders/sorts/filters the
   course-overview table client-side (it is bounded by the visible-course
   list, so client-side sorting is safe here). Rows are keyboard-accessible
   (`tabindex`, Enter-to-navigate) and link to the course view.
3. **Detail tables** — server-paginated (50/page), debounced (300 ms) search,
   sort-by-name/risk select; pager buttons recompute offsets and refetch.
   At-risk rows get a red tint; completed learners get a green check.
4. **Charts** — see below.
5. **Exports** — builds `export.php` links (course + what + format + sesskey).
6. **Graceful degradation** — every fetch has a `.catch` that surfaces a
   Moodle notification without breaking the rest of the page; chart failures
   degrade to the text fallback card.

### Charts — built on Moodle core's chart API

The module imports the real core chart classes:

```js
import ChartLine   from 'core/chart_line';
import ChartBar    from 'core/chart_bar';
import ChartPie    from 'core/chart_pie';
import ChartSeries from 'core/chart_series';
import ChartOutput from 'core/chart_output';
```

- Trend card: `chart_line` with three coloured series (new enrolments,
  active, completions).
- Status doughnut (course view): `chart_pie` + `setDoughnut(true)` with
  bucket colours green/amber/grey.
- Course health (site-wide): `chart_bar` with enrolled vs at-risk per course
  (top 10 by enrolment).

The `drawChart()` helper tries the cheap refresh path first — mutate the
existing chart instance's labels/series and call `output.update()`; if the
installed core doesn't support that it rebuilds the output on a clean node;
any hard failure falls back to a text note. One broken chart never takes the
dashboard down.

`styles.css` covers only what Bootstrap lacks: oversized card values, at-risk
row tint, sortable-header arrows, risk badges (green/amber/red), the
completed check, chart wrapper sizing (fixed-height, absolutely-positioned
canvas for correct responsive resize) and the dashed fallback box.

### Exports — `export.php`

Three CSVs, sesskey-guarded, capability-checked
(`viewcourse` + `export`):

| `what=` | Contents |
|---|---|
| `enrolments` | One row per enrolment snapshot: name, email, method, enrolled-on, status, last access, days inactive, at-risk, risk score, progress %. |
| `completions` | Name, email, percent, completed-on, activities done/total, last access, days inactive, at-risk, risk score. |
| `summary` | The daily rollup rows (date, counts, averages, risk) for the trend window. |

Output uses Moodle's `csv_export_writer` (correct BOM/escaping for Excel),
streams with `Content-Disposition: attachment`, and honours the same search
and sort arguments as the on-screen tables. File names include the course
shortname and a date stamp.

## 12. Database schema reference

All tables are prefixed `local_enrollocus_`, defined in `db/install.xml`.

### `local_enrollocus_enrol` — enrolment snapshots

| Column | Type | Notes |
|---|---|---|
| `userid`, `courseid` | int | unique together |
| `enrolmethod` | char(100) | enrolment instance type (manual, self, cohort…) |
| `timeenrolled` | int | enrolment start timestamp |
| `status` | char(20) | `active` / `suspended` / `expired` |
| `timemodified` | int | last observer touch |

Indexes: unique `(userid, courseid)`, `courseid`.

### `local_enrollocus_completion` — per-user course progress

| Column | Type | Notes |
|---|---|---|
| `userid`, `courseid` | int | unique together |
| `timecompleted` | int, null | set by `course_completed` observer |
| `percentcomplete` | decimal(5,2) | 0–100 |
| `activitiestotal`, `activitiesdone` | int | tracked-activity counters |
| `riskscore` | decimal(5,2) | written by the recompute task |
| `timemodified` | int | |

Indexes: unique `(userid, courseid)`, `courseid`.

### `local_enrollocus_activity` — rolled-up daily activity

Not a log mirror: one row per user × course × activity × day.

| Column | Type | Notes |
|---|---|---|
| `userid`, `courseid`, `cmid` | int | `cmid` null for course-level hits |
| `actiondate` | int | midnight timestamp of the day summarised |
| `viewcount` | int | increments per view |
| `lastaccess` | int, null | latest access stamp for that row |

Indexes: unique `(userid, courseid, cmid, actiondate)`, `(courseid, actiondate)`,
`(courseid, lastaccess)` — the last one keeps "active learners in N days"
cheap.

### `local_enrollocus_stats_daily` — precomputed rollups

One row per course per day, written by the recompute task.

| Column | Type | Meaning |
|---|---|---|
| `courseid`, `statdate` | int | indexed pair |
| `enrolledcount` | int | active enrolments snapshot |
| `completedcount` | int | completions snapshot |
| `activelearners` | int | distinct users active in last 7 days |
| `avgcompletionpct` | decimal(5,2) | mean progress |
| `atriskcount` | int | flagged learners |
| `newenrolments` | int | enrolments *added* that day (delta) |
| `completiontracking` | int | 1 if course tracks activity completion |
| `avgriskscore` | decimal(5,2) | mean risk of enrolled learners |

## 13. Maintenance, privacy and data lifecycle

- **Backups** — the four tables are normal Moodle tables; include them in
  normal DB backups. They are derived data (rebuildable from Moodle's own
  enrol/completion/log tables in principle) but there is no rehydrate tool —
  treat them as derived-but-precious.
- **Growth** — `local_enrollocus_activity` grows one row per
  user × course × activity × day; `stats_daily` one row per course per day.
  At small-to-medium scale this is negligible for years. On very large
  sites, a periodic cleanup of rows older than the longest trend window is
  safe — nothing reads history beyond the trend window (pruning is
  deliberately not automatic).
- **Uninstall** — Moodle drops the tables automatically on plugin removal.
  Nothing is written outside the plugin's own tables (no user preferences,
  no config beyond the three settings).
- **Privacy (GDPR)** — the plugin stores derived, id-keyed data (user ids +
  counts + timestamps), never free-text or content. All capabilities are
  `RISK_PERSONAL`. `classes/privacy/provider.php` plugs all of it, SCORM
  included, into Moodle's own data export and deletion
  (see [SCORM data requests](#data-requests-from-learners)). Snapshots of
  someone who is still enrolled come back as the dashboard keeps counting.
- **Cron requirement** — the 15-minute task needs working cron/Adhoc
  processing. The dashboard itself works without it (live counters move via
  observers), but charts, history and risk scores stay empty.

## 14. Deploying to a live site

The mechanics (requirements, install steps, settings, capability grants) are
covered in [§3 Installation](#3-installation),
[§4 Configuration](#4-configuration) and
[§6 Roles & capabilities](#6-roles--capabilities). This section is the
operational checklist specific to putting this build on a production Moodle
that may already run an earlier version.

### Pre-flight

- [ ] Confirm the site is Moodle 4.0+ and cron runs (the task relies on it).
- [ ] Back up the database — standard practice before any plugin upgrade.
- [ ] If the site runs 0.2.x already: verify `version.php` reports
  `2026082700` so the upgrade path in `db/upgrade.php` executes with its
  savepoints (adds the risk-score / trend / tracking columns, no data loss).
- [ ] If the plugin is new here: expect four tables, six observers, one
  scheduled task and three webservices to be registered at Notifications.

### First-run backfill

1. Visit **Notifications** and complete install/upgrade.
2. **Server → Scheduled tasks** → *Recompute Enrollocus dashboard stats* →
   "Run now". This fills today's rollup, backfills per-user risk scores and
   stamps the completion-tracking flags. Without this step the cards show
   zeros even on a busy site (observers only populate rows as events happen).
3. Reload the dashboard and confirm the summary cards match a spot-check
   against Moodle's own enrolment/completion reports for one course.

### Smoke-test the live flow

Run this six-point test with a test user — it exercises every observer,
webservice, table and export in under five minutes:

1. Enrol a test user in a course → the Enrolled counter ticks up on the next
   poll (≤ poll interval seconds).
2. Open a few activities as that user → last-access / active-learner stats
   move.
3. Mark an activity complete → the completions table's percent moves.
4. Set the at-risk threshold to 1 day, run the task manually → the user
   shows flagged red in tables and counters.
5. Complete the course → completion card + doughnut bucket move, risk drops
   to 0.
6. Export the enrolments/completions CSVs from the course view.

### Going live for real users

- Grant `viewcourse`/`export` via role archetypes or a custom role
  (see §6) — teachers get the dashboard in their course navigation.
- Keep the task at `*/15`; a daily schedule is fine but makes at-risk
  numbers up to a day stale.
- Set the at-risk threshold to match your institution's engagement policy —
  14 days is a sensible default for semester-length courses, 7 for short
  courses.

## 15. Local preview environment (`preview/`)

For development without touching a production site. Two options live in
`preview/`:

- **`setup.ps1` / `setup-xampp.ps1`** — Windows helpers that point a local
  Moodle (e.g. XAMPP) at the plugin, install it via CLI and seed demo data.
- **`docker-compose.yml`** — containerised Moodle + DB for an isolated spin-up.
- **`seed.php`** — CLI script that creates demo courses, users, enrolments,
  activity and completion rows directly in the plugin's snapshot tables so
  the dashboard has something to show immediately. Column list matches
  schema 0.3.0 (includes the risk/trend columns).

See `preview/README.md` for the step-by-step.

### Hosted preview

`preview/railway/Dockerfile` builds Moodle 4.5 with this plugin and demo data,
for any host that runs containers. Build it from the repository root. It needs:

- PostgreSQL, through `PGHOST`, `PGPORT`, `PGUSER`, `PGPASSWORD`, `PGDATABASE`
- `ADMIN_PASSWORD` and `DEMO_PASSWORD` (Moodle's password policy applies)
- a volume at `/var/www/moodledata`, and HTTP on port 80
- `MOODLE_URL`, the public address (on Railway it is worked out)

`preview/render/Dockerfile` is the same site with the database and demo data
inside the image, for hosts without a persistent disk. It needs only
`ADMIN_PASSWORD` (and `MOODLE_URL`, except on Render). **Every restart, sleep or
deploy resets it to the demo state**, uploads and learner links included.

Outgoing email is switched off in both, so copy learner links by hand.

## 16. Developer guide

### File map

```
enrollocus/
├── dashboard.php                 Entry page (capability gate, template, AMD boot)
├── export.php                    CSV exports (sesskey-guarded)
├── lib.php                       Plugin hooks (currently file/packaging support)
├── settings.php                  Admin settings + admin-tree entry
├── styles.css                    Only the CSS Bootstrap doesn't cover
├── version.php                   0.3.0 / 2026082700 / Moodle 4.0+
├── build-amd.mjs                 Zero-dependency AMD bundler (node build-amd.mjs)
├── classes/
│   ├── helper.php                Risk formula, risk levels, visible-course list
│   ├── observer.php              The six event handlers
│   ├── output/renderer.php       Template data prep
│   ├── task/recompute_stats.php  The 15-minute rollup pass
│   └── external/
│       ├── get_dashboard_data.php   Summary + course table + selector feed
│       ├── get_course_detail.php    Paginated/searchable rosters
│       └── get_chart_data.php       Trend/status/health datasets
├── db/
│   ├── access.php                5 capabilities
│   ├── events.php                Observer wiring
│   ├── install.xml               4-table schema
│   ├── services.php              3 external functions
│   ├── tasks.php                 Scheduled task registration
│   └── upgrade.php               0.2.x → 0.3.0 upgrade steps
├── amd/
│   ├── src/dashboard.js          Source (ES modules)
│   └── build/dashboard.js(+min)  Compiled output — what Moodle loads
├── templates/dashboard.mustache  Page body
└── lang/en/local_enrollocus.php  All strings
```

### Making changes

- **JS edits**: modify `amd/src/dashboard.js`, then run `node build-amd.mjs`
  in the plugin root, then bump `$plugin->version` in `version.php` and visit
  Notifications (or purge caches) so Moodle picks up the new build hash.
- **Schema edits**: change `db/install.xml` *and* add a matching
  `db/upgrade.php` block with a new version + `upgrade_plugin_savepoint`.
- **New strings**: add to `lang/en/local_enrollocus.php`; AMD code fetches
  them in `start()`'s string list, mustache uses `{{#str}}`.
- **New webservice**: class in `classes/external/`, register in
  `db/services.php` (note: single-backslash classnames — it's a
  single-quoted PHP string), bump version so the function list refreshes.
- **Conventions**: PHP follows Moodle coding style (4-space indent, yoda-
  friendly comparisons, `global $DB` per function); JS follows Moodle's
  2-space AMD style with JSDoc on exported functions. All strings through
  the language file, all SQL through the DML API with named params.

### Extension points / roadmap

- `viewown` capability + a learner-facing "my progress" page (capability
  already exists).
- `viewcohort` capability for cohort/company-scoped dashboards (already
  defined, deliberately unused).
- Cohort column + filter on rosters (join `cohort_members` in
  `get_course_detail`).
- Email digests for at-risk learners (a new scheduled task reusing
  `helper::risk_score`).
- Alternative risk weights as admin settings (formula already centralised).

## 17. Troubleshooting

| Symptom | Likely cause / fix |
|---|---|
| Dashboard page errors with a PHP parse error | A file was edited after deploy; check the error line — redeploy that file from the repo. |
| Counters move but charts never appear | The recompute task hasn't run — charts need daily stats rows. Run it manually in Scheduled tasks; charts also show a "needs a few days of data" note until history exists. |
| Charts show but tables are empty | You're on the site-wide view — per-learner tables are course-scoped; pick a course in the selector. |
| "charts failed to load" notification | AMD build out of sync with source — re-run `node build-amd.mjs` and purge caches; or a core chart module missing (Moodle 4.0+ required). |
| Risk scores all 0 | Task hasn't run since the 0.3.0 upgrade; run it once. |
| At-risk numbers look wrong after changing the threshold | Thresholds apply on the next task run — stats_daily rows are per-day. |
| Webservice "unknown function" in AJAX | Plugin upgraded without visiting Notifications (function list refresh) — complete the upgrade. |
| Exports 403 | Missing `local/enrollocus:export` capability or a stale sesskey — reload the dashboard page and retry. |
| New-enrolments delta stays 0 | Delta is written by the task for *that day*; enrolments made before the task's first run of the day still count once. |

---

## 18. Version history

| Version | Schema | Highlights |
|---|---|---|
| 0.1.0 | 2026082300 | Initial dashboard: enrolment + completion snapshots, summary cards, per-course drill-down, first chart. |
| 0.2.0 | 2026082300 | Activity rollups, daily stats task, exports, course selector. |
| 0.3.0 | 2026082700 | Risk scores (0–100) per learner + averages, new-enrolments delta, completion-tracking flag, site-wide course table with sorting, chart layer rebuilt on Moodle core chart API, upgrade path from 0.2.x. |
| 0.4.0 | 2026123106 | SCORM library: upload packages, enrol learners by personal link, track results. Fixed all exports, which failed on a missing class. |

---

## 19. SCORM library

Upload a SCORM package once, enrol learners on it, and see how they did.
Learners do **not** need a Moodle account: each gets a personal link.

### Using it
1. Open **SCORM library** from the site-wide dashboard or Site administration.
2. **Upload SCORM course**: a `.zip` with an `imsmanifest.xml` (SCORM 1.2 or 2004).
3. On the course page, paste learners one per line as `name, email`. Copy each
   learner's link, or tick the box to email it (sent by cron, so cron and
   outgoing mail must be set up).
4. Status, score, time spent and last access appear in the learner table.

5. The cards above the form total the course up, and the library compares courses.
   **Download results** gives one row per learner as CSV, Excel, JSON and so on.

### Open share link
One link per course that anyone can use to join by entering a name and email.
Turn it on under **Open share link** on the course page. Optional: a last date
to join, a limit on places, and confirming email addresses.

- Closing the link only stops new learners; those who joined keep their course.
- The same browser is remembered, so opening the link again offers to continue.
- An address that is already enrolled is never let in from the form, since
  anyone could type it. Its owner is emailed the personal link instead.
- With email confirmation and a limit on places, a place is kept for 24 hours
  after signing up. If the emailed link has not been opened by then, the place
  is free for others; opening it later still works while there is room.
- Without email confirmation, names and addresses are whatever people typed.
  Those learners are marked "joined by share link", also in downloads.

How the totals are counted:

- **Completion rate**: completed or passed, out of everyone enrolled.
- **Pass rate**: passed, out of those who passed or failed.
- **Average score / time**: only learners who have a score / have spent time.

**Preview** opens the course without saving anything. **Turn off link** blocks a
learner at once and keeps their results; **Remove** deletes both.

### Data requests from learners
SCORM learners have no Moodle account, so they cannot use Moodle's data
requests. **SCORM library > Learner data requests** finds everyone enrolled with
an email address and downloads (JSON) or deletes it across all courses. Check
that the request really comes from that address before sending anything.

- If a confirmed Moodle account has the same email address, Moodle's own export
  and deletion include the SCORM records too.
- If several confirmed accounts share that address, Moodle's requests leave the
  SCORM records out, because they could belong to any of them. Handle them on
  the page above, before the account is deleted: once a single account is left,
  the remaining records count as that person's.
- Personal links are never part of an export: they give access to the course.
- Deleting a Moodle account by hand does not delete SCORM records; a Moodle
  deletion *request*, or the page above, does.
- Files already downloaded, emails already sent, database backups, and anything
  a course sends to its own servers are outside the plugin's reach.

### How it works
| Piece | Role |
|---|---|
| `scorm/index.php`, `upload.php`, `view.php` | Manager pages, need `managescorm` |
| `scorm/export.php` | Result downloads, need `managescorm` |
| `scorm/privacy.php` | Data requests from learners, needs `managescorm` |
| `scorm/join.php` | Public form behind the open share link |
| `scorm/play.php` | Player: `?t=TOKEN` for learners, `?id=N` for preview |
| `scorm/track.php` | Receives progress; the token is the credential |
| `classes/scorm/manifest.php` | Reads `imsmanifest.xml` |
| `classes/scorm/manager.php` | Packages, enrolment, tracking |
| `thirdparty/scorm-again` | SCORM runtime API (MIT) |

Tables: `local_enrollocus_scorm` (packages), `_scorm_sco` (launchable items),
`_scorm_user` (learners and overall result), `_scorm_trk` (saved state per item).

Results never go backwards: the best score is kept, and reviewing a finished
course does not reopen it. A course is finished when every item is.

### Limits to know about
- **Only upload packages you trust.** They run their own JavaScript on the
  Moodle domain, so a hostile one could act as a logged-in user who opens it.
- **A link proves possession, not identity.** Anyone holding it is recorded as
  that learner.
- Every `managescorm` holder sees every package and learner.
- SCORM 2004 sequencing rules are not applied; items open in any order.

*Documentation for Enrollocus 0.4.0.*
