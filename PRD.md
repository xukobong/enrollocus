# Enrollocus — Product Requirements Document (PRD)

- **Status:** Draft (MVP built, productizing in progress)
- **Version:** 0.2
- **Last updated:** 2026-08-21
- **Plugin component:** `local_enrollocus`

---

## 1. Product Overview

Enrollocus is a Moodle plugin that gives LMS administrators, teachers, and
stakeholders a **unified, real-time-ish view of learning activity**: who enrolled,
who completed (and when), completion rates, engagement telemetry, and who is at
risk of falling behind.

Moodle's built-in reports (Course Participation, Logs, Completion Progress,
Activity Report) are scattered across different pages, scoped per course, and
none of them present a unified, near-real-time picture. Enrollocus replaces
the "open five different reports and mentally stitch them together" workflow
with one dashboard that stays fresh automatically.

The product is deliberately built as a `local_` plugin rather than a `report_`
plugin: a report plugin is scoped to a single course, while Enrollocus needs
a site-wide dashboard that admins/stakeholders can open independently **plus** a
course-level tab. A local plugin can register both.

---

## 2. Problem Statement

| Pain point | Today | With Enrollocus |
|---|---|---|
| Fragmented reporting | Completion, participation, logs and grades live in separate report pages | One dashboard with all of it |
| Stale data | Reports are snapshots; nothing refreshes automatically | Polling keeps the view minutes-fresh |
| No at-risk visibility | Spotting a stalled learner requires manual log digging | Automated at-risk flag: enrolled, incomplete, inactive 14+ days |
| Hard to scan across courses | Site-level view requires cobbling reports together | Site-wide summary cards, per-course drill-down |
| Stakeholder unfriendly | Reports assume teacher/admin vocabulary | Role-scoped views and plain-language summaries |

---

## 3. Goals & Non-Goals

### Goals (MVP — built)
- One dashboard page with summary cards (enrolled, completed, active, at-risk, avg completion %).
- Per-course drill-down tables: Enrolments and Completions, with per-user detail.
- Data pipeline that is **fast and cheap**: event observers write summary rows,
  a cron task precomputes aggregates — the dashboard never aggregates logstore live.
- Real-time feel via AJAX polling (no websockets), with a transparent
  "last updated Xs ago" indicator.
- Role-scoped access via capabilities from day one.

### Non-goals (explicitly deferred)
- Charts / visualizations (Chart.js)
- CSV export
- Email digests / notifications
- Cohort-scoped (multi-tenant) views
- Learner's own-progress view
- Multi-tenancy

---

## 4. Personas & Use Cases

### 4.1 LMS Administrator
Wants the health of the whole site at a glance: total enrollments, completion
rates, and which courses have the most at-risk learners.

- Open site-wide dashboard (`local/enrollocus:viewsitewide`), scan summary
  cards, drill into a specific course's tables, spot at-risk clusters.

### 4.2 Teacher
Wants to know who is actually engaging with their course and who is stalling.

- Open the course tab ("Enrollocus" in course navigation), filter the
  enrolment/completion tables by name, act on at-risk students.

### 4.3 Manager / Stakeholder (Phase 2+)
Doesn't teach, but is accountable for completion. Needs a cohort/company-scoped
view and scheduled summaries they don't have to log in to see.

### 4.4 Learner (Phase 2+)
Wants to see their own progress only — never anyone else's.

---

## 5. Current State (MVP — built)

The MVP dashboard is working end-to-end:

```
local/enrollocus/
├── version.php                                  # plugin metadata (v0.2.0)
├── dashboard.php                                # main page (entry point)
├── lib.php                                      # course nav tab
├── settings.php                                 # pollinterval, atriskdays
├── styles.css                                   # minimal custom CSS
├── db/
│   ├── install.xml                              # 4 tables
│   ├── access.php                               # 5 capabilities
│   ├── events.php                               # 6 observer registrations
│   ├── tasks.php                                # recompute_stats (every 15 min)
│   └── services.php                             # 2 AJAX webservices
├── classes/
│   ├── observer.php                             # real-time summary sync
│   ├── task/recompute_stats.php                 # daily rollups + at-risk flags
│   ├── output/renderer.php                      # Mustache renderer
│   └── external/
│       ├── get_dashboard_data.php               # summary numbers (polled)
│       └── get_course_detail.php                # paginated drill-down tables
├── templates/dashboard.mustache
├── amd/src/dashboard.js                         # poll + render + client filter
└── lang/en/local_enrollocus.php
```

### Data pipeline (the performance decision)
1. **Event observers** (`classes/observer.php`) — on `user_enrolment_created`,
   `course_completed`, `course_module_completion_updated`, `course_module_viewed`,
   etc., write a small row into `local_enrollocus_enrol` / `_completion` /
   `_activity`. Never query `mdl_logstore_standard_log` live — it grows enormous.
2. **Scheduled task** (`classes/task/recompute_stats.php`, every 15 min) — rolls
   per-course daily stats into `local_enrollocus_stats_daily`, including the
   at-risk count (enrolled, incomplete, inactive ≥14 days).
3. **Dashboard reads pre-computed rows only** — summary cards query
   `stats_daily` directly; the AJAX poll hits the same table via webservice.
   Aggregation cost is paid once by cron, not per page view.

### Tables
| Table | Purpose |
|---|---|
| `local_enrollocus_enrol` | user, course, enrol method, enrolled-on, status (active/suspended/expired) |
| `local_enrollocus_completion` | user, course, completed-on, % complete, activities done/total |
| `local_enrollocus_activity` | aggregated per-user per-module daily counts (not a raw log mirror) |
| `local_enrollocus_stats_daily` | precomputed daily rollups per course |

### Permissions (already defined)
| Capability | Context | Default archetypes |
|---|---|---|
| `local/enrollocus:viewsitewide` | System | manager |
| `local/enrollocus:viewcourse` | Course | editingteacher, teacher, manager |
| `local/enrollocus:viewcohort` | System | none (assign manually) |
| `local/enrollocus:viewown` | Course | student |
| `local/enrollocus:export` | Course | editingteacher, manager |

---

## 6. Roadmap

### Phase 1 — Core dashboard ✅ (built)
- [x] Summary cards (enrolled / completed / active / at-risk / avg completion)
- [x] Enrolments & Completions drill-down tables
- [x] Real-time polling + "last updated" indicator
- [x] Client-side name filter
- [x] At-risk row highlighting
- [ ] Course selector on the site-wide page (currently: site-wide shows cards only)

### Phase 2 — Telemetry & logs
- Last access, session counts, time-on-task estimates (from activity-table deltas)
- Per-activity engagement: views, attempts, submissions
- At-risk scoring refinements (login-based flag, stalled-completion flag)
- CSV export (capability already reserved: `local/enrollocus:export`)
- Learner's own-progress view (`local/enrollocus:viewown`)
- Date-range filters on tables

### Phase 3 — Real-time layer & notifications
- Live-updating counters ("enrolled today", "completed today")
- Event-driven notifications: manager alerted when someone completes a mandatory course
- Role-scoped dashboards: admin (site-wide), teacher (own courses), stakeholder (cohort), learner (own progress)
- Cohort/company-scoped views (`local/enrollocus:viewcohort`)

### SCORM library (second core feature)
- [x] Upload SCORM 1.2 / 2004 packages, preview them
- [x] Enrol learners without Moodle accounts, by personal link or email
- [x] Per-learner status, score, time and last access
- [x] Result totals per package, export of SCORM results
- [x] Open share links where learners enter their own name and email, with expiry, places and email check
- [ ] Replace a package with a new version
- [x] Privacy: Moodle privacy provider, and data requests from learners without an account
- [ ] Serve content from a separate domain
- [ ] Results from Moodle's own SCORM activities alongside

### Phase 4 — Reporting & communications
- Scheduled digest emails (daily/weekly summaries to managers)
- Chart.js visualizations: completion trend over time, enrolment funnel, cohort comparison
- Trend data needs a new table (stats_daily already keeps history per day — good foundation)

---

## 7. Where This Product Can Lead (Ideas)

### 7.1 Productization paths
- **Multi-tenant / commercial:** if this becomes a product for multiple
  organisations (each with their own Moodle), cohort-scoped views and IOMAD
  compatibility must be baked in before retrofitting. License-key gating and an
  install-time config wizard if sold commercially.
- **Moodle report builder integration (4.4+):** instead of hand-rolling every
  table/filter/export, expose the summary tables as report-builder sources so
  admins can build custom reports on top of the precomputed data.

### 7.2 Feature directions
- **Risk engine:** score-based at-risk prediction (no login in N days, completion
  stalled at < X% for N days, activity dropping week-over-week) instead of a
  single binary flag. Expose the score so teachers can prioritise.
- **Digest automation:** daily/weekly "who needs attention" emails per teacher;
  monthly executive summaries per stakeholder.
- **Trend analytics:** completion-rate trend lines, enrolment funnels, cohort
  comparisons, time-to-completion distributions.
- **Export & BI:** CSV (Phase 2), then API/webhook exports or a read-only
  database replica so orgs can pipe data into Power BI / Tableau / Looker.
- **Activity analytics:** per-activity engagement heatmaps (views, attempts,
  drop-off), content-level "this module is where learners stall".
- **Notifications:** "course completed" alerts for managers, at-risk alerts for
  teachers, completion celebrations for learners.
- **Learner experience:** "my progress" page with a personal completion plan.

### 7.3 Technical directions
- **Real-time upgrade path:** polling (built) → Server-Sent Events for
  sub-minute freshness where hosting allows → optional WebSocket gateway for
  truly instant counters.
- **Scale:** if logstore-adjacent scale is ever needed, consume events into the
  activity table from a queue (`core\message\api` or a custom adhoc task) rather
  than synchronously in observers.
- **LTI/xAPI interop:** ingest xAPI statements for external activity tracking and
  a single unified engagement score.

---

## 8. Success Metrics

- **Adoption:** % of courses with at-risk learners being acted on by teachers
  (proxy: at-risk count decreasing after teacher engagement).
- **Performance:** dashboard page < 1s; poll endpoint < 100ms with thousands of
  courses; cron run under a minute.
- **Freshness:** dashboard within `pollinterval` (default 30s) of the last cron run.
- **Coverage:** 100% of enrolment/completion events reflected in summary tables
  (observer test coverage).

---

## 9. Risks & Open Questions

- **Event coverage:** observers only capture events fired by Moodle. Manual DB
  edits or legacy enrolment plugins that bypass events will miss syncs — a
  periodic full-reconcile task should be a Phase 2 safeguard.
- **Completion semantics:** `% complete` depends on activity completion tracking
  being enabled per course; courses without it report 0%/no rows. Document this
  for admins (or add a "completion tracking off" indicator).
- **Multi-tenant vs single-site:** single-site first, but schema decisions
  (courseid everywhere, no global aggregates baked into tables) keep the door
  open for cohort scoping.
- **Version floor:** currently Moodle 4.0+; decide whether to raise the floor to
  4.4+ to leverage the report-builder subsystem and newer JS build tooling.
- **Notification channel:** Moodle has no native push; digests via email are the
  realistic Phase 4 channel — decide whether in-app "notifications drawer"
  integration matters.

---

## 10. Quick Reference — Key Decisions Already Made

| Decision | Choice | Rationale |
|---|---|---|
| Plugin type | `local_` plugin | Site-wide page + course tab in one component |
| Data layer | Observer → summary tables → cron rollups | Never aggregate logstore live |
| "Real-time" | AJAX polling (30s default) + freshness indicator | Websockets impractical in typical Moodle hosting |
| Frontend | Moodle AMD (RequireJS) + Mustache, no external frameworks | Works inside Moodle's asset pipeline |
| At-risk definition | Enrolled, incomplete, no activity for `atriskdays` (default 14) | Simple, explainable, configurable |
| Drill-down access | Separate paginated webservice per course | Rosters can be large; keeps site-wide poll cheap |