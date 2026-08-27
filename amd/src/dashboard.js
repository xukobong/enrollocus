// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - dashboard controller.
//
// Fetches the summary numbers, course overview table, drill-down tables and
// chart datasets via the webservices; renders them; provides server-side
// search + pagination + risk ordering on the detail tables; paints the trend /
// status charts with Moodle core's chart classes (core/chart_line,
// core/chart_bar, core/chart_pie rendered through core/chart_output); and
// polls on the admin-configured interval.
//
// Charts are optional sugar: if a chart cannot be built the affected card
// degrades to a text note while every other part of the dashboard keeps
// working.

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {get_string} from 'core/str';
import ChartLine from 'core/chart_line';
import ChartBar from 'core/chart_bar';
import ChartPie from 'core/chart_pie';
import ChartSeries from 'core/chart_series';
import ChartOutput from 'core/chart_output';

const PALETTE = {
    newenrolments: '#17a2b8',
    active: '#10a37f',
    completions: '#f0ad4e',
    enrolled: '#0f6cbf',
    atrisk: '#dc3545',
    buckets: ['#28a745', '#ffc107', '#adb5bd'],
};

/**
 * Initialise the dashboard page.
 *
 * @param {Number} courseid Course id, or 0 for the site-wide view.
 * @param {Number} pollinterval Seconds between data refetches.
 * @param {Number} trenddays Days of history for the charts.
 * @param {String} sesskey Session key for export links.
 */
export const init = (courseid, pollinterval, trenddays, sesskey) => {
    courseid = parseInt(courseid, 10) || 0;
    const pollMs = Math.max(10, parseInt(pollinterval, 10) || 30) * 1000;
    const trendDays = Math.min(90, Math.max(7, parseInt(trenddays, 10) || 14));
    const pageSize = 50;

    const els = {
        enrolled: document.getElementById('enrollocus-card-enrolledcount'),
        completed: document.getElementById('enrollocus-card-completedcount'),
        active: document.getElementById('enrollocus-card-activelearners'),
        atrisk: document.getElementById('enrollocus-card-atriskcount'),
        avgpct: document.getElementById('enrollocus-card-avgcompletionpct'),
        lastupdated: document.getElementById('enrollocus-lastupdated'),
        courseselect: document.getElementById('enrollocus-courseselect'),
        coursesearch: document.getElementById('enrollocus-coursesearch'),
        coursetablebody: document.getElementById('enrollocus-coursetablebody'),
        coursemetainfo: document.getElementById('enrollocus-coursemetainfo'),
        filter: document.getElementById('enrollocus-filter'),
        orderby: document.getElementById('enrollocus-orderby'),
        enroltbody: document.getElementById('enrollocus-enroltbody'),
        comptbody: document.getElementById('enrollocus-comptbody'),
        enrolmeta: document.getElementById('enrollocus-enrolmeta'),
        compmeta: document.getElementById('enrollocus-compmeta'),
        pagerEnrol: document.getElementById('enrollocus-pager-enrol'),
        pagerComp: document.getElementById('enrollocus-pager-comp'),
        chartTrend: document.getElementById('enrollocus-chart-trend'),
        chartStatus: document.getElementById('enrollocus-chart-status'),
        exportEnrolments: document.getElementById('enrollocus-export-enrolments'),
        exportCompletions: document.getElementById('enrollocus-export-completions'),
        exportSummary: document.getElementById('enrollocus-export-summary'),
    };

    const state = {
        generated: null,
        courses: [],
        enrolments: [],
        completions: [],
        enrolPage: 0,
        compPage: 0,
        enrolPages: 1,
        compPages: 1,
        search: '',
        orderby: 'name',
        courseSearch: '',
        courseSortKey: 'enrolledcount',
        courseSortDir: -1,
        charts: {trend: null, status: null},
        chartSignature: null,
        emptyText: '—',
        str: {},
    };
// ---------------------------------------------------------------------
    // Small DOM helpers.
    const setText = (el, text) => {
        if (el) {
            el.textContent = text;
        }
    };

    const cell = (text) => {
        const td = document.createElement('td');
        td.textContent = text;
        return td;
    };

    const emptyRow = (colspan) => {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = colspan;
        td.className = 'text-center text-muted';
        td.textContent = state.str['no_records'] || state.emptyText;
        tr.appendChild(td);
        return tr;
    };

    const statusBadge = (status) => {
        const classes = {
            active: 'badge-success',
            suspended: 'badge-warning',
            expired: 'badge-danger',
        };
        const badge = document.createElement('span');
        badge.className = 'badge ' + (classes[status] || 'badge-secondary');
        badge.textContent = status;
        return badge;
    };

    const riskLevel = (score) => {
        if (score >= 70) {
            return 'high';
        }
        if (score >= 40) {
            return 'medium';
        }
        return 'low';
    };

    const riskBadge = (score) => {
        const level = riskLevel(score);
        const badge = document.createElement('span');
        badge.className = 'enrollocus-risk enrollocus-risk--' + level;
        badge.textContent = Math.round(score);
        badge.title = state.str['risk_' + level] || (level + ' risk');
        return badge;
    };

    const humanize = (secs) => {
        if (secs < 60) {
            return secs + 's';
        }
        if (secs < 3600) {
            return Math.floor(secs / 60) + 'm';
        }
        return Math.floor(secs / 3600) + 'h';
    };

    const updateLastUpdated = () => {
        if (!state.generated) {
            return;
        }
        const diff = Math.max(0, Math.floor(Date.now() / 1000) - state.generated);
        get_string('lastupdated', 'local_enrollocus', humanize(diff))
            .then((text) => setText(els.lastupdated, text))
            .catch((error) => Notification.exception(error));
    };

    // ---------------------------------------------------------------------
    // Summary cards.
    const renderSummary = (data) => {
        const courses = data.courses || [];
        state.courses = courses;
        const enrolled = courses.reduce((sum, course) => sum + (course.enrolledcount || 0), 0);
        const completed = courses.reduce((sum, course) => sum + (course.completedcount || 0), 0);
        const active = courses.reduce((sum, course) => sum + (course.activelearners || 0), 0);
        const atrisk = courses.reduce((sum, course) => sum + (course.atriskcount || 0), 0);
        // Weighted average so summing per-course rows matches the server paint.
        const avg = enrolled
            ? courses.reduce((sum, course) => sum + (course.avgcompletionpct || 0) * (course.enrolledcount || 0), 0) / enrolled
            : 0;

        setText(els.enrolled, enrolled);
        setText(els.completed, completed);
        setText(els.active, active);
        setText(els.atrisk, atrisk);
        setText(els.avgpct, avg.toFixed(1) + '%');
        if (els.atrisk) {
            els.atrisk.classList.toggle('text-danger', atrisk > 0);
        }

        state.generated = data.generated;
        updateLastUpdated();
    };
// ---------------------------------------------------------------------
    // Site-wide course overview table.
    const courseSort = (a, b) => {
        const key = state.courseSortKey;
        if (key === 'fullname') {
            const av = (a.fullname || '').toLowerCase();
            const bv = (b.fullname || '').toLowerCase();
            return av < bv ? -state.courseSortDir : av > bv ? state.courseSortDir : 0;
        }
        const av = parseFloat(a[key] || 0);
        const bv = parseFloat(b[key] || 0);
        return (av - bv) * state.courseSortDir;
    };

    const renderCourseTable = () => {
        if (!els.coursetablebody) {
            return;
        }
        const query = state.courseSearch.toLowerCase();
        const rows = state.courses
            .filter((course) => !query || (course.fullname || '').toLowerCase().indexOf(query) !== -1)
            .sort(courseSort);

        setText(els.coursemetainfo, rows.length + ' / ' + state.courses.length);

        els.coursetablebody.innerHTML = '';
        if (!rows.length) {
            els.coursetablebody.appendChild(emptyRow(8));
            return;
        }
        rows.forEach((course) => {
            const tr = document.createElement('tr');
            tr.className = 'enrollocus-courserow';
            tr.setAttribute('role', 'link');
            tr.setAttribute('tabindex', '0');
            tr.title = course.fullname;

            const name = document.createElement('td');
            const link = document.createElement('a');
            link.href = 'dashboard.php?courseid=' + course.courseid;
            link.textContent = course.fullname || ('Course ' + course.courseid);
            if (!course.completiontracking) {
                const note = document.createElement('span');
                note.className = 'text-muted small';
                note.textContent = ' · ' + state.str['completion_off'];
                link.appendChild(note);
            }
            name.appendChild(link);
            tr.appendChild(name);

            tr.appendChild(cell(course.enrolledcount || 0));
            tr.appendChild(cell(course.completedcount || 0));
            tr.appendChild(cell(parseFloat(course.avgcompletionpct || 0).toFixed(1) + '%'));
            tr.appendChild(cell(course.activelearners || 0));

            const atriskTd = document.createElement('td');
            if (course.atriskcount > 0) {
                const badge = document.createElement('span');
                badge.className = 'badge badge-danger';
                badge.textContent = course.atriskcount;
                atriskTd.appendChild(badge);
            } else {
                atriskTd.textContent = '0';
            }
            tr.appendChild(atriskTd);

            const riskTd = document.createElement('td');
            riskTd.appendChild(riskBadge(parseFloat(course.avgriskscore || 0)));
            tr.appendChild(riskTd);

            tr.appendChild(cell(course.newenrolments || 0));

            tr.addEventListener('click', () => {
                window.location.href = 'dashboard.php?courseid=' + course.courseid;
            });
            tr.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    window.location.href = 'dashboard.php?courseid=' + course.courseid;
                }
            });

            els.coursetablebody.appendChild(tr);
        });
    };

    const updateSortIndicators = () => {
        if (!els.coursetablebody) {
            return;
        }
        document.querySelectorAll('.enrollocus-sortable').forEach((th) => {
            const active = th.getAttribute('data-sortkey') === state.courseSortKey;
            th.classList.toggle('enrollocus-sort-asc', active && state.courseSortDir > 0);
            th.classList.toggle('enrollocus-sort-desc', active && state.courseSortDir < 0);
            th.classList.toggle('enrollocus-sorted', active);
        });
    };

    const syncCourseSelector = (availablecourses) => {
        if (!els.courseselect || !availablecourses || !availablecourses.length) {
            return;
        }
        const keep = new Set(availablecourses.map((c) => parseInt(c.id, 10)));
        keep.add(courseid); // The page we are on must always stay selectable.
        Array.from(els.courseselect.options).forEach((option) => {
            const value = parseInt(option.value, 10) || 0;
            if (value === 0 || keep.has(value)) {
                option.removeAttribute('hidden');
            } else {
                option.setAttribute('hidden', '');
            }
        });
    };
// ---------------------------------------------------------------------
    // Detail tables (server-side search, pagination and risk ordering).
    const renderEnrolments = (rows) => {
        els.enroltbody.innerHTML = '';
        if (!rows.length) {
            els.enroltbody.appendChild(emptyRow(6));
            return;
        }
        rows.forEach((row) => {
            const tr = document.createElement('tr');
            if (row.atrisk) {
                tr.classList.add('enrollocus-atrisk');
            }
            tr.appendChild(cell(row.fullname));
            tr.appendChild(cell(row.enrolmethod || '—'));
            tr.appendChild(cell(row.timeenrolled || '—'));
            const tdstatus = document.createElement('td');
            tdstatus.appendChild(statusBadge(row.status));
            tr.appendChild(tdstatus);
            tr.appendChild(cell(row.lastaccess || '—'));
            const tdrisk = document.createElement('td');
            tdrisk.appendChild(riskBadge(row.riskscore || 0));
            tr.appendChild(tdrisk);
            els.enroltbody.appendChild(tr);
        });
    };

    const renderCompletions = (rows) => {
        els.comptbody.innerHTML = '';
        if (!rows.length) {
            els.comptbody.appendChild(emptyRow(6));
            return;
        }
        rows.forEach((row) => {
            const tr = document.createElement('tr');
            if (row.atrisk) {
                tr.classList.add('enrollocus-atrisk');
            }
            const name = document.createElement('td');
            name.textContent = row.fullname;
            if (parseFloat(row.percentcomplete || 0) >= 100) {
                const ok = document.createElement('span');
                ok.className = 'enrollocus-check';
                ok.textContent = ' ✓';
                ok.setAttribute('aria-label', 'completed');
                name.appendChild(ok);
            }
            tr.appendChild(name);
            tr.appendChild(cell(parseFloat(row.percentcomplete || 0).toFixed(1) + '%'));
            tr.appendChild(cell(row.timecompleted || '—'));
            tr.appendChild(cell(row.activitiesdone + ' / ' + row.activitiestotal));
            tr.appendChild(cell(row.lastaccess || '—'));
            const tdrisk = document.createElement('td');
            tdrisk.appendChild(riskBadge(row.riskscore || 0));
            tr.appendChild(tdrisk);
            els.comptbody.appendChild(tr);
        });
    };

    const renderPager = (container, page, pages, onPrev, onNext) => {
        if (!container) {
            return;
        }
        container.innerHTML = '';

        const prev = document.createElement('button');
        prev.type = 'button';
        prev.className = 'btn btn-sm btn-outline-secondary mr-1';
        prev.textContent = '‹';
        prev.setAttribute('aria-label', 'Previous page');
        prev.disabled = page <= 0;
        prev.addEventListener('click', (e) => {
            e.preventDefault();
            onPrev();
        });

        const label = document.createElement('span');
        label.className = 'mx-1 text-muted small';
        label.textContent = state.str['pager_page_of']
            .replace('{$a->page}', String(page + 1))
            .replace('{$a->total}', String(pages));

        const next = document.createElement('button');
        next.type = 'button';
        next.className = 'btn btn-sm btn-outline-secondary ml-1';
        next.textContent = '›';
        next.setAttribute('aria-label', 'Next page');
        next.disabled = page >= pages - 1;
        next.addEventListener('click', (e) => {
            e.preventDefault();
            onNext();
        });

        container.appendChild(prev);
        container.appendChild(label);
        container.appendChild(next);
    };
const updateEnrol = (data) => {
        state.enrolments = (data.enrolments && data.enrolments.rows) || [];
        state.enrolPages = Math.max(1, Math.ceil((data.enrolments ? data.enrolments.total : 0) / pageSize));
        state.enrolPage = Math.min(state.enrolPage, state.enrolPages - 1);
        renderEnrolments(state.enrolments);
        renderPager(els.pagerEnrol, state.enrolPage, state.enrolPages,
            () => { state.enrolPage = Math.max(0, state.enrolPage - 1); fetchEnrolPage(); },
            () => { state.enrolPage = Math.min(state.enrolPages - 1, state.enrolPage + 1); fetchEnrolPage(); });
        setText(els.enrolmeta, state.enrolments.length ? '' : state.str['no_records']);
        state.generated = data.generated;
        updateLastUpdated();
    };

    const updateComp = (data) => {
        state.completions = (data.completions && data.completions.rows) || [];
        state.compPages = Math.max(1, Math.ceil((data.completions ? data.completions.total : 0) / pageSize));
        state.compPage = Math.min(state.compPage, state.compPages - 1);
        renderCompletions(state.completions);
        renderPager(els.pagerComp, state.compPage, state.compPages,
            () => { state.compPage = Math.max(0, state.compPage - 1); fetchCompPage(); },
            () => { state.compPage = Math.min(state.compPages - 1, state.compPage + 1); fetchCompPage(); });
        setText(els.compmeta, state.completions.length ? '' : state.str['no_records']);
        state.generated = data.generated;
        updateLastUpdated();
    };

    // ---------------------------------------------------------------------
    // Charts (built with Moodle core's chart classes — core/chart_line,
    // core/chart_bar, core/chart_pie — rendered by core/chart_output on top
    // of the Chart.js build bundled in core). One entry object per chart so
    // subsequent polls can refresh the existing output cheaply.
    const chartEntries = {trend: {}, status: {}};

    const chartFallback = (element, message) => {
        if (!element) {
            return;
        }
        const fallback = element.parentElement.querySelector('.enrollocus-chart-fallback');
        if (fallback) {
            fallback.textContent = message;
            fallback.classList.remove('d-none');
        }
        element.classList.add('d-none');
    };

    // Bring a chart card back after a fallback was shown (fresh data arrived).
    const chartUnfallback = (element) => {
        if (!element) {
            return;
        }
        const fallback = element.parentElement.querySelector('.enrollocus-chart-fallback');
        if (fallback) {
            fallback.classList.add('d-none');
        }
        element.classList.remove('d-none');
    };

    // Build or refresh one chart. The cheap path mutates the existing chart
    // instance's labels/series and asks the output to update; if the installed
    // Moodle core does not support that, fall back to rebuilding the output on
    // a clean node. Any hard failure degrades to the text fallback so one
    // broken chart never takes the rest of the dashboard down.
    const drawChart = (element, entry, chartFactory) => {
        if (!element) {
            return;
        }
        let chart = null;
        try {
            chart = chartFactory();
            if (entry.output && entry.chart) {
                entry.chart.setLabels(chart.getLabels());
                entry.chart.setSeries(chart.getSeries());
                entry.output.update();
                return;
            }
            entry.chart = chart;
            entry.output = new ChartOutput(element, chart);
            return;
        } catch (error) {
            entry.output = null;
        }
        try {
            element.innerHTML = '';
            entry.chart = chart || chartFactory();
            entry.output = new ChartOutput(element, entry.chart);
        } catch (error) {
            entry.output = null;
            chartFallback(element, state.str['no_records']);
        }
    };

    const paintTrend = (data) => {
        if (!els.chartTrend) {
            return;
        }
        const newTotal = data.newenrolments.reduce((a, b) => a + b, 0);
        const activeTotal = data.active.reduce((a, b) => a + b, 0);
        const completionTotal = data.completions.reduce((a, b) => a + b, 0);
        if (newTotal + activeTotal + completionTotal === 0) {
            if (!chartEntries.trend.output) {
                chartFallback(els.chartTrend, state.str['chart_available_from']);
            }
            return;
        }
        chartUnfallback(els.chartTrend);

        drawChart(els.chartTrend, chartEntries.trend, () => {
            const chart = new ChartLine();
            chart.setLabels(data.labels);
            const newSeries = new ChartSeries(state.str['chart_newenrolments'], data.newenrolments);
            newSeries.setColor(PALETTE.newenrolments);
            const activeSeries = new ChartSeries(state.str['chart_active'], data.active);
            activeSeries.setColor(PALETTE.active);
            const completedSeries = new ChartSeries(state.str['chart_completed'], data.completions);
            completedSeries.setColor(PALETTE.completions);
            chart.addSeries(newSeries);
            chart.addSeries(activeSeries);
            chart.addSeries(completedSeries);
            return chart;
        });
    };
const paintStatus = (data) => {
        if (!els.chartStatus) {
            return;
        }

        if (courseid > 0) {
            // Course view: completion status doughnut.
            const total = data.buckets.reduce((sum, b) => sum + b.value, 0);
            if (!total) {
                if (!chartEntries.status.output) {
                    chartFallback(els.chartStatus, state.str['chart_available_from']);
                }
                return;
            }
            chartUnfallback(els.chartStatus);
            drawChart(els.chartStatus, chartEntries.status, () => {
                const chart = new ChartPie();
                chart.setDoughnut(true);
                chart.setLabels(data.buckets.map((b) => b.label));
                const series = new ChartSeries('', data.buckets.map((b) => b.value));
                series.setColors(PALETTE.buckets);
                chart.addSeries(series);
                return chart;
            });
            return;
        }

        // Site-wide view: enrolled vs at-risk per course (top by size).
        const courses = (data.courses || []).slice(0, 10);
        if (!courses.length) {
            if (!chartEntries.status.output) {
                chartFallback(els.chartStatus, state.str['chart_available_from']);
            }
            return;
        }
        chartUnfallback(els.chartStatus);
        drawChart(els.chartStatus, chartEntries.status, () => {
            const chart = new ChartBar();
            chart.setLabels(courses.map((c) => c.shortname || ('Course ' + c.courseid)));
            const enrolled = new ChartSeries(state.str['chart_enrolled'], courses.map((c) => c.enrolledcount));
            enrolled.setColor(PALETTE.enrolled);
            const atrisk = new ChartSeries(state.str['chart_atrisk'], courses.map((c) => c.atriskcount));
            atrisk.setColor(PALETTE.atrisk);
            chart.addSeries(enrolled);
            chart.addSeries(atrisk);
            return chart;
        });
    };

    const fetchCharts = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_chart_data',
            args: {courseid: courseid, days: trendDays},
        }])[0].then((data) => {
            const signature = JSON.stringify({
                l: data.labels, n: data.newenrolments, a: data.active,
                c: data.completions, b: data.buckets, cs: data.courses,
            });
            if (signature === state.chartSignature) {
                return;
            }
            state.chartSignature = signature;
            return Promise.all([paintTrend(data), paintStatus(data)]);
        }).catch((error) => Notification.exception(error));
    };
// ---------------------------------------------------------------------
    // Data fetchers.
    const fetchSummary = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_dashboard_data',
            args: {courseid: courseid},
        }])[0]
            .then((data) => {
                renderSummary(data);
                syncCourseSelector(data.availablecourses);
                renderCourseTable();
                updateSortIndicators();
            })
            .catch((error) => Notification.exception(error));
    };

    const fetchEnrolPage = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_course_detail',
            args: {
                courseid: courseid,
                limit: pageSize,
                offset: state.enrolPage * pageSize,
                search: state.search,
                orderby: state.orderby,
            },
        }])[0]
            .then(updateEnrol)
            .catch((error) => Notification.exception(error));
    };

    const fetchCompPage = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_course_detail',
            args: {
                courseid: courseid,
                limit: pageSize,
                offset: state.compPage * pageSize,
                search: state.search,
                orderby: state.orderby,
            },
        }])[0]
            .then(updateComp)
            .catch((error) => Notification.exception(error));
    };

    const fetchDetail = () => {
        if (courseid <= 0) {
            return Promise.resolve();
        }
        return Promise.all([fetchEnrolPage(), fetchCompPage()]);
    };

    // ---------------------------------------------------------------------
    // Export links (sesskey-guarded same-origin downloads).
    const exportUrl = (what, format) => {
        return 'export.php?courseid=' + courseid + '&what=' + what +
            '&format=' + format + '&sesskey=' + encodeURIComponent(sesskey);
    };

    const setupExports = () => {
        if (els.exportEnrolments) {
            els.exportEnrolments.href = exportUrl('enrolments', 'csv');
        }
        if (els.exportCompletions) {
            els.exportCompletions.href = exportUrl('completions', 'csv');
        }
        if (els.exportSummary) {
            els.exportSummary.href = exportUrl('summary', 'csv');
        }
    };

    // ---------------------------------------------------------------------
    // Event wiring.
    const bindEvents = () => {
        if (els.courseselect) {
            els.courseselect.addEventListener('change', (e) => {
                const target = parseInt(e.target.value, 10) || 0;
                window.location.href = 'dashboard.php?courseid=' + target;
            });
        }

        if (els.coursesearch) {
            els.coursesearch.addEventListener('input', (e) => {
                state.courseSearch = e.target.value.trim();
                renderCourseTable();
            });
            document.querySelectorAll('.enrollocus-sortable').forEach((th) => {
                th.addEventListener('click', () => {
                    const key = th.getAttribute('data-sortkey');
                    if (!key) {
                        return;
                    }
                    if (state.courseSortKey === key) {
                        state.courseSortDir = -state.courseSortDir;
                    } else {
                        state.courseSortKey = key;
                        state.courseSortDir = key === 'fullname' ? 1 : -1;
                    }
                    updateSortIndicators();
                    renderCourseTable();
                });
            });
        }

        if (els.filter) {
            let filterTimer = null;
            els.filter.addEventListener('input', (e) => {
                if (filterTimer) {
                    clearTimeout(filterTimer);
                }
                filterTimer = setTimeout(() => {
                    state.search = e.target.value.trim();
                    state.enrolPage = 0;
                    state.compPage = 0;
                    fetchDetail();
                }, 300);
            });
        }

        if (els.orderby) {
            els.orderby.addEventListener('change', (e) => {
                state.orderby = e.target.value === 'riskscore' ? 'riskscore' : 'name';
                state.enrolPage = 0;
                state.compPage = 0;
                fetchDetail();
            });
        }
    };

    // ---------------------------------------------------------------------
    // Startup.
    const start = async () => {
        const strKeys = [
            'no_records', 'chart_newenrolments', 'chart_active', 'chart_completed',
            'chart_enrolled', 'chart_atrisk', 'chart_available_from', 'completion_off',
            'risk_high', 'risk_medium', 'risk_low', 'pager_page_of',
        ];
        try {
            const strings = await Promise.all(strKeys.map((key) => get_string(key, 'local_enrollocus')));
            strKeys.forEach((key, index) => {
                state.str[key] = strings[index];
            });
        } catch (error) {
            Notification.exception(error);
        }

        setupExports();
        bindEvents();

        fetchSummary();
        if (courseid > 0) {
            fetchDetail();
        }
        fetchCharts();

        const pollTimer = setInterval(() => {
            fetchSummary();
            if (courseid > 0) {
                fetchDetail();
            }
            fetchCharts();
        }, pollMs);

        const ticker = setInterval(updateLastUpdated, 1000);

        window.addEventListener('beforeunload', () => {
            clearInterval(pollTimer);
            clearInterval(ticker);
        });
    };

    start().catch((error) => Notification.exception(error));
};