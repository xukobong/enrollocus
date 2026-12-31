<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Adds an "Enrollocus" tab into the course secondary navigation
 * for anyone with the course-level view capability.
 */
function local_enrollocus_extend_navigation_course($navigation, $course, $context) {
    if (!has_capability('local/enrollocus:viewcourse', $context)) {
        return;
    }

    $url = new moodle_url('/local/enrollocus/dashboard.php', ['courseid' => $course->id]);
    $navigation->add(
        get_string('pluginname', 'local_enrollocus'),
        $url,
        navigation_node::TYPE_CUSTOM,
        null,
        'enrollocus',
        new pix_icon('i/report', '')
    );
}

/**
 * Serves the files of a SCORM package.
 *
 * Path: /{context}/local_enrollocus/scormcontent/{access}/{packageid}/{path}
 * where {access} is a learner's token, or "preview" for a SCORM manager.
 */
function local_enrollocus_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_SYSTEM
            || $filearea !== \local_enrollocus\scorm\manager::FILEAREA || count($args) < 3) {
        return false;
    }

    $access = array_shift($args);
    $packageid = (int) array_shift($args);
    if ($access === 'preview') {
        require_login(null, false);
        require_capability('local/enrollocus:managescorm', $context);
    } else {
        $learner = \local_enrollocus\scorm\manager::get_learner_by_token($access);
        if (!$learner || (int) $learner->packageid !== $packageid) {
            return false;
        }
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_enrollocus', $filearea, $packageid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    // The learner's token is in the URL; do not leak it to sites the content links to.
    header('Referrer-Policy: same-origin');
    // Private caching: a shared cache must not outlive a revoked link.
    $options['cacheability'] = 'private';
    // Packages are web pages: always show them, never force a download.
    send_stored_file($file, HOURSECS, 0, false, $options);
}
