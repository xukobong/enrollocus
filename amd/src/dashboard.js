// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - dashboard controller.
//
// Fetches the summary numbers and the per-course drill-down tables via the
// webservices, renders them, filters the tables client-side by name and polls
// on the admin-configured interval. No external JS frameworks - this module
// compiles through Moodle's grunt AMD build.
//
// TODO Phase 2: charts, CSV export, email digests, cohort-scoped views,
//               learner own-progress view, multi-tenancy.

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {get_string} from 'core/str';

/**
 * Initialise the dashboard page.
 *
 * @param {Number} courseid Course id, or 0 for the site-wide view.
 * @param {Number} pollinterval Seconds between data refetches.
 */
export const init = (courseid, pollinterval) => {
    courseid = parseInt(courseid, 10) || 0;
    const pollMs = Math.max(10, parseInt(pollinterval, 10) || 30) * 1000;
    const pageSize = 50;

    const els = {
        enrolled: document.getElementById('enrollocus-card-enrolledcount'),
        completed: document.getElementById('enrollocus-card-completedcount'),
        active: document.getElementById('enrollocus-card-activelearners'),
        atrisk: document.getElementById('enrollocus-card-atriskcount'),
        avgpct: document.getElementById('enrollocus-card-avgcompletionpct'),
        lastupdated: document.getElementById('enrollocus-lastupdated'),
        filter: document.getElementById('enrollocus-filter'),
        enroltbody: document.getElementById('enrollocus-enroltbody'),
        comptbody: document.getElementById('enrollocus-comptbody'),
        enrolmeta: document.getElementById('enrollocus-enrolmeta'),
        compmeta: document.getElementById('enrollocus-compmeta'),
    };

    const state = {
        generated: null,
        enrolments: [],
        completions: [],
        emptyText: '',
    };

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
        td.textContent = state.emptyText;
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

    const renderEnrolments = (rows) => {
        els.enroltbody.innerHTML = '';
        if (!rows.length) {
            els.enroltbody.appendChild(emptyRow(4));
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
            els.enroltbody.appendChild(tr);
        });
    };

    const renderCompletions = (rows) => {
        els.comptbody.innerHTML = '';
        if (!rows.length) {
            els.comptbody.appendChild(emptyRow(4));
            return;
        }
        rows.forEach((row) => {
            const tr = document.createElement('tr');
            if (row.atrisk) {
                tr.classList.add('enrollocus-atrisk');
            }
            tr.appendChild(cell(row.fullname));
            tr.appendChild(cell(parseFloat(row.percentcomplete || 0).toFixed(1) + '%'));
            tr.appendChild(cell(row.timecompleted || '—'));
            tr.appendChild(cell(row.activitiesdone + ' / ' + row.activitiestotal));
            els.comptbody.appendChild(tr);
        });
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

    const updateSummary = (data) => {
        const courses = data.courses || [];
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

        state.generated = data.generated;
        updateLastUpdated();
    };

    const updateDetail = (data) => {
        state.enrolments = (data.enrolments && data.enrolments.rows) || [];
        state.completions = (data.completions && data.completions.rows) || [];
        applyFilter();
        updateMeta(els.enrolmeta, state.enrolments.length, data.enrolments ? data.enrolments.total : 0);
        updateMeta(els.compmeta, state.completions.length, data.completions ? data.completions.total : 0);
        state.generated = data.generated;
        updateLastUpdated();
    };

    const updateMeta = (el, shown, total) => {
        if (!el) {
            return;
        }
        if (total > shown) {
            get_string('showing_of', 'local_enrollocus', {shown: shown, total: total})
                .then((text) => setText(el, text))
                .catch((error) => Notification.exception(error));
        } else {
            setText(el, '');
        }
    };

    // Client-side filter over the rows already fetched; no refetch needed.
    const applyFilter = () => {
        const query = (els.filter ? els.filter.value : '').trim().toLowerCase();
        const byName = (row) => !query || row.fullname.toLowerCase().indexOf(query) !== -1;
        renderEnrolments(state.enrolments.filter(byName));
        renderCompletions(state.completions.filter(byName));
    };

    const fetchSummary = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_dashboard_data',
            args: {courseid: courseid},
        }])[0]
            .then(updateSummary)
            .catch((error) => Notification.exception(error));
    };

    const fetchDetail = () => {
        return Ajax.call([{
            methodname: 'local_enrollocus_get_course_detail',
            args: {courseid: courseid, limit: pageSize, offset: 0},
        }])[0]
            .then(updateDetail)
            .catch((error) => Notification.exception(error));
    };

    const start = async () => {
        try {
            state.emptyText = await get_string('no_records', 'local_enrollocus');
        } catch (error) {
            state.emptyText = '—';
        }

        if (els.filter) {
            els.filter.addEventListener('input', applyFilter);
        }

        fetchSummary();
        if (courseid > 0) {
            fetchDetail();
        }

        const pollTimer = setInterval(() => {
            fetchSummary();
            if (courseid > 0) {
                fetchDetail();
            }
        }, pollMs);

        // Keep the "last updated Xs ago" label ticking between polls.
        const ticker = setInterval(updateLastUpdated, 1000);

        window.addEventListener('beforeunload', () => {
            clearInterval(pollTimer);
            clearInterval(ticker);
        });
    };

    start().catch((error) => Notification.exception(error));
};