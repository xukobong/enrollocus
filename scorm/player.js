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
        autocommitSeconds: 3,
        // One shape for both SCORM versions; see manager::save_track().
        renderCommonCommitFields: true,
        alwaysSendTotalTime: true
    };
    if (config.commiturl) {
        settings.lmsCommitUrl = config.commiturl;
        // Remember the last save, for the wait in load() below.
        settings.requestHandler = function(commit) {
            commit.saveid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
            try {
                window.sessionStorage.setItem(config.commiturl, commit.saveid);
            } catch (e) {
                // Storage is blocked: only the wait is lost.
            }
            return commit;
        };
    }

    var api = is12 ? new window.Scorm12API(settings) : new window.Scorm2004API(settings);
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

    function launch(cmi) {
        api.loadFromJSON(cmi);
        frame.src = config.launch;
    }

    if (config.cmi) {
        launch(config.cmi);
        return;
    }
    var lastsave = null;
    try {
        lastsave = window.sessionStorage.getItem(config.commiturl);
    } catch (e) {
        // Storage is blocked.
    }

    // After a quick reload the previous page's final save may still be on its
    // way, so look again for a few seconds until the server has it.
    function load(tries) {
        return fetch(config.commiturl, {cache: 'no-store'}).then(function(response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        }).then(function(saved) {
            if (lastsave && saved.saveid !== lastsave && tries > 0) {
                return new Promise(function(resolve) {
                    window.setTimeout(resolve, 500);
                }).then(function() {
                    return load(tries - 1);
                });
            }
            return saved.cmi;
        });
    }

    // Never launch without the saved state: the content would start from
    // scratch and overwrite it.
    load(8).then(launch).catch(function() {
        document.getElementById('scorm-loadfailed').hidden = false;
    });
})();
