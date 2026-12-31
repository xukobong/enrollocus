<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - one SCORM package: enrol learners, share links, see results.

require_once(__DIR__ . '/../../../config.php');
require_login(null, false);

use local_enrollocus\scorm\manager;

$id        = required_param('id', PARAM_INT);
$action    = optional_param('action', '', PARAM_ALPHA);
$learnerid = optional_param('learner', 0, PARAM_INT);
$confirm   = optional_param('confirm', 0, PARAM_BOOL);
$page      = optional_param('page', 0, PARAM_INT);
$perpage   = 50;

$context = context_system::instance();
require_capability('local/enrollocus:managescorm', $context);

$package = $DB->get_record('local_enrollocus_scorm', ['id' => $id], '*', MUST_EXIST);
$libraryurl = new moodle_url('/local/enrollocus/scorm/index.php');
$url = new moodle_url('/local/enrollocus/scorm/view.php', ['id' => $id]);

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(format_string($package->name));
$PAGE->set_heading(format_string($package->name));
$PAGE->navbar->add(get_string('scorm_library', 'local_enrollocus'), $libraryurl);
$PAGE->navbar->add(format_string($package->name));

if ($action !== '') {
    require_sesskey();
    $learner = $learnerid
        ? $DB->get_record('local_enrollocus_scorm_user', ['id' => $learnerid, 'packageid' => $id], '*', MUST_EXIST)
        : null;

    if ($action === 'newlink') {
        manager::renew_open_link($id);
        redirect($url, get_string('scorm_open_renewed', 'local_enrollocus'), null, \core\output\notification::NOTIFY_SUCCESS);
    } else if (($action === 'remove' && $learner) || $action === 'delete') {
        if (!$confirm) {
            $question = $action === 'remove'
                ? get_string('scorm_remove_confirm', 'local_enrollocus', s($learner->name))
                : get_string('scorm_delete_confirm', 'local_enrollocus', s($package->name));
            echo $OUTPUT->header();
            echo $OUTPUT->confirm($question, new moodle_url($url, [
                'action' => $action, 'learner' => $learnerid, 'confirm' => 1, 'sesskey' => sesskey(),
            ]), $url);
            echo $OUTPUT->footer();
            die;
        }
        if ($action === 'delete') {
            manager::delete_package($id);
            redirect($libraryurl, get_string('scorm_deleted', 'local_enrollocus'));
        }
        manager::remove_learner($learner->id);
    } else if ($action === 'toggle' && $learner) {
        $DB->set_field('local_enrollocus_scorm_user', 'active', $learner->active ? 0 : 1, ['id' => $learner->id]);
    } else if ($action === 'invite' && $learner && $learner->active) {
        manager::queue_invite($learner->id);
        redirect($url, get_string('scorm_invite_queued', 'local_enrollocus', s($learner->email)));
    }
    redirect($url);
}

$form = new \local_enrollocus\form\scorm_enrol($url);
if ($data = $form->get_data()) {
    [$learners, $invalid] = manager::parse_learners($data->learners);
    $added = manager::enrol($id, $learners, !empty($data->sendemail));

    $message = get_string('scorm_enrolled', 'local_enrollocus', $added);
    if (count($learners) > $added) {
        $message .= ' ' . get_string('scorm_enrolled_existing', 'local_enrollocus', count($learners) - $added);
    }
    if ($invalid) {
        $message .= ' ' . get_string('scorm_enrolled_invalid', 'local_enrollocus', s(implode(' | ', $invalid)));
    }
    redirect($url, $message, null, $invalid
        ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
}

$openform = new \local_enrollocus\form\scorm_open($url, ['package' => $package]);
if ($data = $openform->get_data()) {
    manager::save_open_link($id, !empty($data->openactive), (int) $data->openexpiry, (int) $data->openlimit,
        !empty($data->openverify));
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$total = $DB->count_records('local_enrollocus_scorm_user', ['packageid' => $id]);
$badges = [
    'notstarted' => 'secondary', 'incomplete' => 'info', 'completed' => 'success', 'passed' => 'success', 'failed' => 'danger',
];
$rows = [];
foreach ($DB->get_records('local_enrollocus_scorm_user', ['packageid' => $id], 'name ASC, id ASC', '*',
        $page * $perpage, $perpage) as $learner) {
    $rows[] = [
        'id'         => $learner->id,
        'name'       => $learner->name,
        'email'      => $learner->email,
        'link'       => manager::get_link($learner)->out(false),
        'active'     => (bool) $learner->active,
        'joined'     => (bool) $learner->selfenrolled,
        'unconfirmed' => (bool) $learner->heldtill,
        'status'     => get_string('scorm_status_' . $learner->status, 'local_enrollocus'),
        'badge'      => $badges[$learner->status],
        'score'      => manager::format_percent($learner->score === null ? null : (float) $learner->score),
        'time'       => $learner->totaltime ? format_time($learner->totaltime) : '-',
        'lastaccess' => $learner->lastaccess ? userdate($learner->lastaccess, get_string('strftimedatetimeshort', 'langconfig')) : '-',
        'invited'    => (bool) $learner->timeinvited,
    ];
}

$summary = manager::get_summaries($id)[$id];
$cards = [
    ['label' => get_string('summary_enrolled', 'local_enrollocus'), 'value' => $summary->enrolled],
    ['label' => get_string('scorm_completionrate', 'local_enrollocus'), 'value' => manager::format_percent($summary->completionrate)],
    ['label' => get_string('scorm_passrate', 'local_enrollocus'), 'value' => manager::format_percent($summary->passrate)],
    ['label' => get_string('scorm_avgscore', 'local_enrollocus'), 'value' => manager::format_percent($summary->avgscore)],
    ['label' => get_string('scorm_avgtime', 'local_enrollocus'), 'value' => $summary->avgtime ? format_time($summary->avgtime) : '-'],
];
$statuses = [];
foreach ($badges as $status => $badge) {
    if ($summary->$status > 0) {
        $statuses[] = [
            'label' => get_string('scorm_status_' . $status, 'local_enrollocus'),
            'count' => $summary->$status,
            'badge' => $badge,
        ];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_enrollocus/scorm_package', [
    'id'          => $id,
    'sesskey'     => sesskey(),
    'actionurl'   => $url->out(false),
    'libraryurl'  => $libraryurl->out(false),
    'previewurl'  => (new moodle_url('/local/enrollocus/scorm/play.php', ['id' => $id]))->out(false),
    'version'     => $package->scormversion,
    'enrolform'   => $form->render(),
    'openform'    => $openform->render(),
    'hasopenlink' => (bool) $package->openactive,
    'haslearners' => $total > 0,
    'total'       => $total,
    'cards'       => $cards,
    'statuses'    => $statuses,
    'download'    => $total ? $OUTPUT->download_dataformat_selector(
        get_string('scorm_download', 'local_enrollocus'),
        new moodle_url('/local/enrollocus/scorm/export.php'), 'format', ['id' => $id, 'sesskey' => sesskey()]) : '',
    'learners'    => $rows,
    'pagingbar'   => $OUTPUT->paging_bar($total, $page, $perpage, $url),
]);
echo $OUTPUT->footer();
