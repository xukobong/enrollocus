// Enrollocus - SCORM player glue.
//
// Puts a scorm-again API on the window, where the content expects to find it,
// then loads the content into the frame.
(function() {
    'use strict';

    var config = JSON.parse(document.getElementById('scorm-config').textContent);
    var frame = document.getElementById('scorm-frame');
    var is12 = config.version === '1.2';

    var settings = {
        autocommit: true,
        // One shape for both SCORM versions; see manager::save_track().
        renderCommonCommitFields: true,
        alwaysSendTotalTime: true
    };
    if (config.commiturl) {
        settings.lmsCommitUrl = config.commiturl;
    }

    var api = is12 ? new window.Scorm12API(settings) : new window.Scorm2004API(settings);
    api.loadFromJSON(config.cmi);
    window[is12 ? 'API' : 'API_1484_11'] = api;

    api.on(is12 ? 'LMSFinish' : 'Terminate', function() {
        document.getElementById('scorm-finished').hidden = false;
    });
    api.on('CommitError', function() {
        document.getElementById('scorm-unsaved').hidden = false;
    });
    api.on('CommitSuccess', function() {
        document.getElementById('scorm-unsaved').hidden = true;
    });

    // Unload the content first, so it can report its results before the next
    // page reads them.
    document.querySelectorAll('a[data-leave]').forEach(function(link) {
        link.addEventListener('click', function(e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey) {
                return;
            }
            e.preventDefault();
            frame.src = 'about:blank';
            window.setTimeout(function() {
                window.location.href = link.href;
            }, 500);
        });
    });

    frame.src = config.launch;
})();
