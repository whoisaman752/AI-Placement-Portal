/**
 * assessment/proctoring.js
 * Phase 6 — Stage 6.3
 *
 * Proctoring module — two public surfaces:
 *
 *   ProctoringReadiness  — pre-test readiness / capability checks
 *   ProctoringEngine     — runtime browser-event monitoring (Stage 6.1 / 6.2)
 *
 * Architectural rules:
 *   - Only one instance of each exists per page
 *   - ProctoringReadiness runs first; on success it calls the provided callback
 *   - That callback (in take-test.php) calls ProctoringEngine.init() — once
 *   - No duplicate listeners, no duplicate events
 *   - Assessment is never blocked by a non-required proctoring failure
 *   - No webcam, no face detection, no AI (future stages)
 */

/* =========================================================================
   PART 0 — CAMERA MANAGER (Stage 6.6.1)
   Webcam Consent, Request, Live Preview, Monitoring & Resource Cleanup
   ========================================================================= */

const CameraManager = (function () {

    const WEBCAM_STATE = {
        NOT_REQUESTED: 'NOT_REQUESTED',
        REQUESTING:    'REQUESTING',
        ACTIVE:        'ACTIVE',
        DENIED:        'DENIED',
        UNAVAILABLE:   'UNAVAILABLE',
        ERROR:         'ERROR',
        STOPPED:       'STOPPED'
    };

    let _state                = WEBCAM_STATE.NOT_REQUESTED;
    let _stream               = null;
    let _isRequesting         = false;
    let _assessmentTerminated = false;
    let _sessionId            = null;
    let _apiBase              = null;
    let _onStateChange        = null;
    let _trackEndedHandler    = null;
    let _trackMuteHandler     = null;
    let _trackUnmuteHandler   = null;

    // DOM references
    let _enableBtn   = null;
    let _retryBtn    = null;
    let _stopBtn     = null;
    let _previewWrap = null;
    let _videoEl     = null;
    let _pipWrap     = null;
    let _pipVideo    = null;

    function _logMediaEvent(eventType, detail = {}) {
        if (!_sessionId || !_apiBase) return;
        fetch(_apiBase + 'log_proctoring_event.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({
                session_id:   _sessionId,
                event_type:   eventType,
                event_detail: JSON.stringify(detail)
            })
        }).catch(err => console.warn('CameraManager: log error:', err));
    }

    function _stopTracks() {
        if (_stream) {
            _stream.getTracks().forEach(track => {
                if (_trackEndedHandler) {
                    track.removeEventListener('ended', _trackEndedHandler);
                }
                if (_trackMuteHandler) {
                    track.removeEventListener('mute', _trackMuteHandler);
                }
                if (_trackUnmuteHandler) {
                    track.removeEventListener('unmute', _trackUnmuteHandler);
                }
                try { track.stop(); } catch (e) {}
            });
            _stream = null;
        }
        if (_videoEl) {
            _videoEl.srcObject = null;
        }
        if (_pipVideo) {
            _pipVideo.srcObject = null;
        }
    }

    function _transition(newState, userMessage = '', detailObj = null) {
        _state = newState;
        _updateUI(newState, userMessage);
        if (typeof _onStateChange === 'function') {
            _onStateChange(newState, userMessage, detailObj);
        }
    }

    function _updateUI(state, message) {
        if (!_enableBtn) return;

        switch (state) {
            case WEBCAM_STATE.NOT_REQUESTED:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = false;
                _enableBtn.innerHTML = '<span aria-hidden="true">📷</span> Enable Camera';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_previewWrap) _previewWrap.style.display = 'none';
                break;

            case WEBCAM_STATE.REQUESTING:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = true;
                _enableBtn.innerHTML = '<span aria-hidden="true">◌</span> Waiting for permission…';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                break;

            case WEBCAM_STATE.ACTIVE:
                _enableBtn.style.display = 'none';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) {
                    _stopBtn.style.display = 'inline-flex';
                    _stopBtn.disabled = false;
                }
                if (_previewWrap) _previewWrap.style.display = 'block';
                break;

            case WEBCAM_STATE.DENIED:
            case WEBCAM_STATE.UNAVAILABLE:
            case WEBCAM_STATE.ERROR:
                _enableBtn.style.display = 'none';
                if (_retryBtn) {
                    _retryBtn.style.display = 'inline-flex';
                    _retryBtn.disabled = false;
                }
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_previewWrap) _previewWrap.style.display = 'none';
                break;

            case WEBCAM_STATE.STOPPED:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = false;
                _enableBtn.innerHTML = '<span aria-hidden="true">📷</span> Re-enable Camera';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_previewWrap) _previewWrap.style.display = 'none';
                break;
        }
    }

    function _onTrackEnded() {
        if (_state === WEBCAM_STATE.ACTIVE) {
            _stopTracks();
            _transition(WEBCAM_STATE.STOPPED, 'Camera feed ended or device disconnected. Click retry to reconnect.');
            _logMediaEvent('WEBCAM_STOPPED', {
                source: 'camera_manager',
                reason: 'track_ended_unexpectedly'
            });
        }
    }

    return {
        STATE: WEBCAM_STATE,

        init: function (sessionId, apiBase, onStateChange) {
            _sessionId     = sessionId;
            _apiBase       = apiBase;
            _onStateChange = onStateChange;

            _enableBtn   = document.getElementById('rc-btn-camera-enable');
            _retryBtn    = document.getElementById('rc-btn-camera-retry');
            _stopBtn     = document.getElementById('rc-btn-camera-stop');
            _previewWrap = document.getElementById('rc-camera-preview-wrap');
            _videoEl     = document.getElementById('rc-camera-video');
            _pipWrap     = document.getElementById('proc-camera-pip');
            _pipVideo    = document.getElementById('proc-camera-pip-video');

            if (_enableBtn) {
                _enableBtn.onclick = () => CameraManager.requestCamera();
            }
            if (_retryBtn) {
                _retryBtn.onclick = () => CameraManager.requestCamera();
            }
            if (_stopBtn) {
                _stopBtn.onclick = () => CameraManager.stopCamera(true);
            }

            _transition(WEBCAM_STATE.NOT_REQUESTED, 'Click "Enable Camera" below to verify your webcam (optional).');
        },

        requestCamera: function () {
            if (_assessmentTerminated) return Promise.resolve(false);
            if (_isRequesting) return Promise.resolve(false);

            // 1. Verify secure context
            if (window.isSecureContext !== true) {
                const msg = 'Camera requires a secure context (HTTPS or localhost).';
                _transition(WEBCAM_STATE.ERROR, msg);
                _logMediaEvent('WEBCAM_ERROR', { error_name: 'InsecureContext' });
                return Promise.resolve(false);
            }

            // 2. Verify API support
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                const msg = 'Camera API is not supported in this browser.';
                _transition(WEBCAM_STATE.UNAVAILABLE, msg);
                _logMediaEvent('WEBCAM_ERROR', { error_name: 'ApiUnsupported' });
                return Promise.resolve(false);
            }

            _isRequesting = true;
            _stopTracks();
            _transition(WEBCAM_STATE.REQUESTING, 'Waiting for camera permission…');

            return navigator.mediaDevices.getUserMedia({ video: true, audio: false })
                .then(stream => {
                    _isRequesting = false;
                    if (_assessmentTerminated) {
                        stream.getTracks().forEach(t => { try { t.stop(); } catch(e){} });
                        return false;
                    }

                    _stream = stream;
                    if (_videoEl) {
                        _videoEl.srcObject = stream;
                        _videoEl.autoplay = true;
                        _videoEl.muted = true;
                        _videoEl.playsInline = true;
                        const playPromise = _videoEl.play();
                        if (playPromise !== undefined) {
                            playPromise.catch(e => console.warn('CameraManager video play warning:', e));
                        }
                    }

                    const track = stream.getVideoTracks()[0];
                    if (track) {
                        _trackEndedHandler = _onTrackEnded;
                        track.addEventListener('ended', _trackEndedHandler);

                        _trackMuteHandler = () => {
                            if (_state === WEBCAM_STATE.ACTIVE) {
                                _transition(WEBCAM_STATE.STOPPED, 'Camera feed was muted or paused by system controls.');
                                _logMediaEvent('WEBCAM_STOPPED', {
                                    source: 'camera_manager',
                                    reason: 'track_muted'
                                });
                            }
                        };
                        _trackUnmuteHandler = () => {
                            if (_state === WEBCAM_STATE.STOPPED && _stream) {
                                _transition(WEBCAM_STATE.ACTIVE, 'Camera feed restored.');
                            }
                        };
                        track.addEventListener('mute', _trackMuteHandler);
                        track.addEventListener('unmute', _trackUnmuteHandler);
                    }
                    stream.addEventListener('inactive', _onTrackEnded);

                    _transition(WEBCAM_STATE.ACTIVE, 'Camera is active. Preview is visible below.');
                    _logMediaEvent('WEBCAM_STARTED', {
                        source: 'readiness_check',
                        device_label: (track && track.label) ? 'detected' : 'unknown'
                    });
                    return true;
                })
                .catch(err => {
                    _isRequesting = false;
                    if (_assessmentTerminated) return false;

                    let targetState = WEBCAM_STATE.ERROR;
                    let eventType   = 'WEBCAM_ERROR';
                    let userMsg     = 'Could not access camera. You can retry or proceed without a camera.';
                    const errName   = err.name || 'UNKNOWN_ERROR';

                    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                        targetState = WEBCAM_STATE.DENIED;
                        eventType   = 'WEBCAM_DENIED';
                        userMsg     = 'Camera permission was denied. Click "Retry Camera" to try again or proceed without a camera.';
                    } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
                        targetState = WEBCAM_STATE.UNAVAILABLE;
                        eventType   = 'WEBCAM_ERROR';
                        userMsg     = 'No camera device found on this system. You may still proceed with the assessment.';
                    } else if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
                        targetState = WEBCAM_STATE.ERROR;
                        eventType   = 'WEBCAM_ERROR';
                        userMsg     = 'Camera is busy or in use by another application. Please close other camera apps and retry.';
                    } else if (err.name === 'OverconstrainedError') {
                        targetState = WEBCAM_STATE.ERROR;
                        eventType   = 'WEBCAM_ERROR';
                        userMsg     = 'Camera constraints could not be satisfied.';
                    } else if (err.name === 'SecurityError') {
                        targetState = WEBCAM_STATE.ERROR;
                        eventType   = 'WEBCAM_ERROR';
                        userMsg     = 'Browser security policy blocked camera access.';
                    }

                    _transition(targetState, userMsg);
                    _logMediaEvent(eventType, {
                        source:     'readiness_check',
                        error_name: errName
                    });
                    return false;
                });
        },

        stopCamera: function (userInitiated = false) {
            if (_state === WEBCAM_STATE.STOPPED && !_stream) return;
            _stopTracks();
            _transition(WEBCAM_STATE.STOPPED, 'Camera stopped. Click "Re-enable Camera" to turn it back on.');
            if (userInitiated) {
                _logMediaEvent('WEBCAM_STOPPED', {
                    source: 'readiness_check',
                    reason: 'user_stopped'
                });
            }
        },

        attachPIP: function () {
            if (_state === WEBCAM_STATE.ACTIVE && _stream && _pipWrap && _pipVideo) {
                _pipVideo.srcObject = _stream;
                _pipVideo.autoplay = true;
                _pipVideo.muted = true;
                _pipVideo.playsInline = true;
                _pipWrap.style.display = 'block';
                const p = _pipVideo.play();
                if (p !== undefined) p.catch(() => {});
            }
        },

        detachPIP: function () {
            if (_pipWrap) _pipWrap.style.display = 'none';
            if (_pipVideo) _pipVideo.srcObject = null;
        },

        cleanup: function () {
            _assessmentTerminated = true;
            this.detachPIP();
            _stopTracks();
            _state = WEBCAM_STATE.STOPPED;
        },

        getState: function () {
            return _state;
        },

        getStream: function () {
            return _stream;
        },

        isActive: function () {
            return _state === WEBCAM_STATE.ACTIVE && _stream !== null;
        }
    };
})();

// Expose CameraManager on window for global access and testing
if (typeof window !== 'undefined') {
    window.CameraManager = CameraManager;
}

/* =========================================================================
   PART 0.5 — SCREEN SHARE MANAGER (Stage 6.6.4)
   Screen-Sharing Consent, Request, Monitoring & Resource Cleanup
   ========================================================================= */

const ScreenShareManager = (function () {

    const SCREEN_STATE = {
        NOT_REQUESTED: 'NOT_REQUESTED',
        REQUESTING:    'REQUESTING',
        ACTIVE:        'ACTIVE',
        DENIED:        'DENIED',
        UNAVAILABLE:   'UNAVAILABLE',
        ERROR:         'ERROR',
        STOPPED:       'STOPPED'
    };

    let _state                = SCREEN_STATE.NOT_REQUESTED;
    let _stream               = null;
    let _isRequesting         = false;
    let _assessmentTerminated = false;
    let _sessionId            = null;
    let _apiBase              = null;
    let _onStateChange        = null;
    let _trackEndedHandler    = null;
    let _trackMuteHandler     = null;
    let _trackUnmuteHandler   = null;
    let _displaySurface       = 'unknown';

    // DOM references
    let _enableBtn   = null;
    let _retryBtn    = null;
    let _stopBtn     = null;
    let _statusWrap  = null;
    let _surfaceLbl  = null;
    let _inTestBadge = null;

    function _logMediaEvent(eventType, detail = {}) {
        if (!_sessionId || !_apiBase) return;
        fetch(_apiBase + 'log_proctoring_event.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({
                session_id:   _sessionId,
                event_type:   eventType,
                event_detail: JSON.stringify(detail)
            })
        }).catch(err => console.warn('ScreenShareManager: log error:', err));
    }

    function _stopTracks() {
        if (_stream) {
            _stream.getTracks().forEach(track => {
                if (_trackEndedHandler) {
                    track.removeEventListener('ended', _trackEndedHandler);
                }
                if (_trackMuteHandler) {
                    track.removeEventListener('mute', _trackMuteHandler);
                }
                if (_trackUnmuteHandler) {
                    track.removeEventListener('unmute', _trackUnmuteHandler);
                }
                try { track.stop(); } catch (e) {}
            });
            _stream = null;
        }
        if (_inTestBadge) {
            _inTestBadge.style.display = 'none';
        }
    }

    function _transition(newState, userMessage = '', detailObj = null) {
        _state = newState;
        _updateUI(newState, userMessage);
        if (typeof _onStateChange === 'function') {
            _onStateChange(newState, userMessage, detailObj);
        }
    }

    function _updateUI(state, message) {
        if (!_enableBtn) return;

        switch (state) {
            case SCREEN_STATE.NOT_REQUESTED:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = false;
                _enableBtn.innerHTML = '<span aria-hidden="true">🖥️</span> Share Screen';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_statusWrap) _statusWrap.style.display = 'none';
                break;

            case SCREEN_STATE.REQUESTING:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = true;
                _enableBtn.innerHTML = '<span aria-hidden="true">◌</span> Waiting for permission…';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                break;

            case SCREEN_STATE.ACTIVE:
                _enableBtn.style.display = 'none';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) {
                    _stopBtn.style.display = 'inline-flex';
                    _stopBtn.disabled = false;
                }
                if (_statusWrap) {
                    _statusWrap.style.display = 'flex';
                }
                if (_surfaceLbl) {
                    const surfaceNames = {
                        'monitor': 'Entire Screen',
                        'window':  'Application Window',
                        'browser': 'Browser Tab'
                    };
                    _surfaceLbl.textContent = surfaceNames[_displaySurface] || 'Screen Shared';
                }
                break;

            case SCREEN_STATE.DENIED:
            case SCREEN_STATE.UNAVAILABLE:
            case SCREEN_STATE.ERROR:
                _enableBtn.style.display = 'none';
                if (_retryBtn) {
                    _retryBtn.style.display = 'inline-flex';
                    _retryBtn.disabled = false;
                }
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_statusWrap) _statusWrap.style.display = 'none';
                break;

            case SCREEN_STATE.STOPPED:
                _enableBtn.style.display = 'inline-flex';
                _enableBtn.disabled = false;
                _enableBtn.innerHTML = '<span aria-hidden="true">🖥️</span> Re-share Screen';
                if (_retryBtn) _retryBtn.style.display = 'none';
                if (_stopBtn) _stopBtn.style.display = 'none';
                if (_statusWrap) _statusWrap.style.display = 'none';
                break;
        }
    }

    function _onTrackEnded() {
        if (_state === SCREEN_STATE.ACTIVE) {
            _stopTracks();
            _transition(SCREEN_STATE.STOPPED, 'Screen sharing stopped by user or browser controls.');
            _logMediaEvent('SCREEN_SHARE_STOPPED', {
                source: 'screen_manager',
                reason: 'track_ended_unexpectedly'
            });
            if (typeof window.showProctoringToast === 'function') {
                window.showProctoringToast('Screen sharing was stopped. You may continue your assessment.');
            }
        }
    }

    return {
        STATE: SCREEN_STATE,

        init: function (sessionId, apiBase, onStateChange) {
            _sessionId     = sessionId;
            _apiBase       = apiBase;
            _onStateChange = onStateChange;

            _enableBtn   = document.getElementById('rc-btn-screen-enable');
            _retryBtn    = document.getElementById('rc-btn-screen-retry');
            _stopBtn     = document.getElementById('rc-btn-screen-stop');
            _statusWrap  = document.getElementById('rc-screen-status-wrap');
            _surfaceLbl  = document.getElementById('rc-screen-surface-label');
            _inTestBadge = document.getElementById('screen-share-indicator');

            if (_enableBtn) {
                _enableBtn.onclick = () => ScreenShareManager.requestScreenShare();
            }
            if (_retryBtn) {
                _retryBtn.onclick = () => ScreenShareManager.requestScreenShare();
            }
            if (_stopBtn) {
                _stopBtn.onclick = () => ScreenShareManager.stopScreenShare(true);
            }

            _transition(SCREEN_STATE.NOT_REQUESTED, 'Click "Share Screen" below to enable screen sharing (optional).');
        },

        requestScreenShare: function () {
            if (_assessmentTerminated) return Promise.resolve(false);
            if (_isRequesting) return Promise.resolve(false);

            // 1. Verify secure context
            if (window.isSecureContext !== true) {
                const msg = 'Screen sharing requires a secure context (HTTPS or localhost).';
                _transition(SCREEN_STATE.ERROR, msg);
                _logMediaEvent('SCREEN_SHARE_ERROR', { error_name: 'InsecureContext' });
                return Promise.resolve(false);
            }

            // 2. Verify API support
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
                const msg = 'Screen-sharing API is not supported in this browser.';
                _transition(SCREEN_STATE.UNAVAILABLE, msg);
                _logMediaEvent('SCREEN_SHARE_ERROR', { error_name: 'ApiUnsupported' });
                return Promise.resolve(false);
            }

            _isRequesting = true;
            _stopTracks();
            _transition(SCREEN_STATE.REQUESTING, 'Waiting for screen selection…');

            return navigator.mediaDevices.getDisplayMedia({ video: true, audio: false })
                .then(stream => {
                    _isRequesting = false;
                    if (_assessmentTerminated) {
                        stream.getTracks().forEach(t => { try { t.stop(); } catch(e){} });
                        return false;
                    }

                    _stream = stream;

                    const track = stream.getVideoTracks()[0];
                    if (track) {
                        _trackEndedHandler = _onTrackEnded;
                        track.addEventListener('ended', _trackEndedHandler);

                        _trackMuteHandler = () => {
                            if (_state === SCREEN_STATE.ACTIVE) {
                                _transition(SCREEN_STATE.STOPPED, 'Screen sharing was paused or muted by system.');
                                _logMediaEvent('SCREEN_SHARE_STOPPED', {
                                    source: 'screen_manager',
                                    reason: 'track_muted'
                                });
                            }
                        };
                        _trackUnmuteHandler = () => {
                            if (_state === SCREEN_STATE.STOPPED && _stream) {
                                _transition(SCREEN_STATE.ACTIVE, 'Screen sharing is active.');
                            }
                        };
                        track.addEventListener('mute', _trackMuteHandler);
                        track.addEventListener('unmute', _trackUnmuteHandler);

                        if (typeof track.getSettings === 'function') {
                            const settings = track.getSettings();
                            _displaySurface = settings.displaySurface || 'screen';
                        } else {
                            _displaySurface = 'screen';
                        }
                    } else {
                        _displaySurface = 'screen';
                    }

                    stream.addEventListener('inactive', _onTrackEnded);

                    _transition(SCREEN_STATE.ACTIVE, 'Screen sharing is active.');
                    _logMediaEvent('SCREEN_SHARE_STARTED', {
                        source:          'readiness_check',
                        display_surface: _displaySurface
                    });
                    return true;
                })
                .catch(err => {
                    _isRequesting = false;
                    if (_assessmentTerminated) return false;

                    let targetState = SCREEN_STATE.ERROR;
                    let eventType   = 'SCREEN_SHARE_ERROR';
                    let userMsg     = 'Could not start screen sharing. You can retry or proceed without screen sharing.';
                    const errName   = err.name || 'UNKNOWN_ERROR';

                    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                        targetState = SCREEN_STATE.DENIED;
                        eventType   = 'SCREEN_SHARE_DENIED';
                        userMsg     = 'Screen sharing was cancelled or denied. Click "Retry Screen Share" to try again or proceed.';
                    } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
                        targetState = SCREEN_STATE.UNAVAILABLE;
                        eventType   = 'SCREEN_SHARE_ERROR';
                        userMsg     = 'No display source available to capture.';
                    } else if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
                        targetState = SCREEN_STATE.ERROR;
                        eventType   = 'SCREEN_SHARE_ERROR';
                        userMsg     = 'Screen capture could not be started by the operating system or browser.';
                    } else if (err.name === 'OverconstrainedError') {
                        targetState = SCREEN_STATE.ERROR;
                        eventType   = 'SCREEN_SHARE_ERROR';
                        userMsg     = 'Screen constraints could not be satisfied.';
                    } else if (err.name === 'SecurityError') {
                        targetState = SCREEN_STATE.ERROR;
                        eventType   = 'SCREEN_SHARE_ERROR';
                        userMsg     = 'Browser security policy blocked screen sharing.';
                    }

                    _transition(targetState, userMsg);
                    _logMediaEvent(eventType, {
                        source:     'readiness_check',
                        error_name: errName
                    });
                    return false;
                });
        },

        stopScreenShare: function (userInitiated = false) {
            if (_state === SCREEN_STATE.STOPPED && !_stream) return;
            _stopTracks();
            _transition(SCREEN_STATE.STOPPED, 'Screen sharing stopped. Click "Re-share Screen" to turn it back on.');
            if (userInitiated) {
                _logMediaEvent('SCREEN_SHARE_STOPPED', {
                    source: 'readiness_check',
                    reason: 'user_stopped'
                });
            }
        },

        attachIndicator: function () {
            if (_state === SCREEN_STATE.ACTIVE && _inTestBadge) {
                _inTestBadge.style.display = 'inline-flex';
            }
        },

        detachIndicator: function () {
            if (_inTestBadge) {
                _inTestBadge.style.display = 'none';
            }
        },

        cleanup: function () {
            _assessmentTerminated = true;
            this.detachIndicator();
            _stopTracks();
            _state = SCREEN_STATE.STOPPED;
        },

        getState: function () {
            return _state;
        },

        getStream: function () {
            return _stream;
        },

        isActive: function () {
            return _state === SCREEN_STATE.ACTIVE && _stream !== null;
        },

        getDisplaySurface: function () {
            return _displaySurface;
        }
    };
})();

// Expose ScreenShareManager on window for global access and testing
if (typeof window !== 'undefined') {
    window.ScreenShareManager = ScreenShareManager;
}

/* =========================================================================
   PART 1 — PROCTORING READINESS
   ========================================================================= */

const ProctoringReadiness = (function () {

    // ── Internal state ────────────────────────────────────────────────────
    let _sessionId  = null;
    let _apiBase    = null;
    let _onSuccess  = null;     // callback → called when all REQUIRED checks pass

    // Readiness states
    const STATE = {
        CHECKING:      'CHECKING',
        READY:         'READY',
        READY_WARNING: 'READY_WARNING',
        BLOCKED:       'BLOCKED',
        ERROR:         'ERROR'
    };
    let _state = STATE.CHECKING;

    // Check classification
    const CLASSIFICATION = {
        REQUIRED:      'REQUIRED',
        OPTIONAL:      'OPTIONAL',
        INFORMATIONAL: 'INFORMATIONAL'
    };

    // Results for each check
    const _results = {
        js:         { status: 'CHECKING', detail: '' },
        visibility: { status: 'CHECKING', detail: '' },
        fs_api:     { status: 'CHECKING', detail: '' },
        fs_entry:   { status: 'CHECKING', detail: '' },   // needs user gesture
        secure:     { status: 'CHECKING', detail: '' },
        browser:    { status: 'CHECKING', detail: '' },
        webcam:     { status: 'SKIPPED',  detail: '' },   // Stage 6.6.1 — starts as SKIPPED / Optional
        screen:     { status: 'SKIPPED',  detail: '' }    // Stage 6.6.4 — starts as SKIPPED / Optional
    };

    // Check classifications — document reasoning
    //
    //   REQUIRED: js, visibility, fs_api, fs_entry, secure, browser
    //     Stage 6.6.2: secure is promoted from INFORMATIONAL to REQUIRED because
    //     getUserMedia and getDisplayMedia both require a secure context. On XAMPP,
    //     http://localhost qualifies as a secure context (window.isSecureContext === true),
    //     so local development is unaffected. A production deployment on plain HTTP
    //     would correctly block the assessment here.
    //
    //   OPTIONAL: webcam, screen
    //     Stage 6.6.2 adds passive API-presence checks for navigator.mediaDevices.
    //     getUserMedia (webcam) and getDisplayMedia (screen sharing). These checks
    //     ONLY detect whether the browser API exists — they do NOT request permission,
    //     access any stream, or capture any media. A missing API or unavailable hardware
    //     does NOT block the assessment under current project policy.
    //
    const _classification = {
        js:         CLASSIFICATION.REQUIRED,
        visibility: CLASSIFICATION.REQUIRED,
        fs_api:     CLASSIFICATION.REQUIRED,
        fs_entry:   CLASSIFICATION.REQUIRED,
        secure:     CLASSIFICATION.REQUIRED,
        browser:    CLASSIFICATION.REQUIRED,
        webcam:     CLASSIFICATION.OPTIONAL,
        screen:     CLASSIFICATION.OPTIONAL
    };

    // Safelist of event types introduced for readiness (also added to server PHP)
    const READINESS_EVENTS = new Set([
        'PROCTORING_READY',
        'PROCTORING_NOT_READY',
        'FULLSCREEN_READY',
        'FULLSCREEN_FAILED'
    ]);

    const MAX_DETAIL_LENGTH = 1024;

    // ── Event logger (readiness-specific; mirrors _logEvent in ProctoringEngine) ─
    function _logReadinessEvent(eventType, detailObj = {}) {
        if (!_sessionId || !_apiBase) return;

        let detailStr;
        try {
            detailStr = JSON.stringify(detailObj);
        } catch (e) {
            detailStr = JSON.stringify({ error: 'detail_serialisation_failed' });
        }
        if (detailStr.length > MAX_DETAIL_LENGTH) {
            detailStr = JSON.stringify({ error: 'detail_too_large', truncated: true });
        }

        fetch(_apiBase + 'log_proctoring_event.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id:   _sessionId,
                event_type:   eventType,
                event_detail: detailStr
            })
        }).catch(err => console.warn('ProctoringReadiness: log error:', err));
    }

    // ── DOM helpers ───────────────────────────────────────────────────────
    function _setCheckRow(key, status) {
        const row = document.getElementById('rc-row-' + key);
        if (!row) return;
        const badge = row.querySelector('.rc-badge');
        if (!badge) return;

        const map = {
            CHECKING:    { cls: 'rc-checking', text: 'Checking…',     icon: '◌' },
            READY:       { cls: 'rc-ready',    text: 'Ready',          icon: '✓' },
            ACTIVE:      { cls: 'rc-ready',    text: 'Camera Active',  icon: '✓' },
            WARNING:     { cls: 'rc-warning',  text: 'Warning',        icon: '⚠' },
            DENIED:      { cls: 'rc-warning',  text: 'Denied',         icon: '⚠' },
            UNAVAILABLE: { cls: 'rc-warning',  text: 'Unavailable',    icon: '✕' },
            FAILED:      { cls: 'rc-failed',   text: 'Not Ready',      icon: '✕' },
            SKIPPED:     { cls: 'rc-skipped',  text: 'Optional',       icon: '○' },
            STOPPED:     { cls: 'rc-skipped',  text: 'Stopped',        icon: '○' },
            INFO:        { cls: 'rc-info',     text: 'See below',      icon: '○' }
        };
        const cfg = map[status] || map['CHECKING'];

        badge.className  = 'rc-badge ' + cfg.cls;
        badge.textContent = cfg.icon + ' ' + cfg.text;
        badge.setAttribute('aria-label', cfg.text);
    }

    function _setDetail(key, msg, isError) {
        const el = document.getElementById('rc-detail-' + key);
        if (!el) return;
        el.textContent = msg;
        el.className   = 'rc-detail-text ' + (isError ? 'rc-detail-error' : 'rc-detail-note');
        el.style.display = msg ? 'block' : 'none';
    }

    function _showOverallStatus(state) {
        const statusEl = document.getElementById('rc-overall-status');
        if (!statusEl) return;

        const map = {
            [STATE.CHECKING]:      { cls: 'rc-overall-checking', text: 'Verifying your browser…' },
            [STATE.READY]:         { cls: 'rc-overall-ready',    text: 'All checks passed. You may begin.' },
            [STATE.READY_WARNING]: { cls: 'rc-overall-warn',     text: 'Ready with informational notes. You may begin.' },
            [STATE.BLOCKED]:       { cls: 'rc-overall-blocked',  text: 'One or more required checks failed. Please resolve the issues above.' },
            [STATE.ERROR]:         { cls: 'rc-overall-error',    text: 'An unexpected error occurred. Please refresh the page.' }
        };
        const cfg = map[state] || map[STATE.CHECKING];

        statusEl.className   = 'rc-overall ' + cfg.cls;
        statusEl.textContent = cfg.text;
        statusEl.setAttribute('aria-live', 'polite');
    }

    function _updateStartButton() {
        const btn = document.getElementById('rc-btn-start');
        if (!btn) return;

        const blocked = _state === STATE.BLOCKED || _state === STATE.CHECKING || _state === STATE.ERROR;
        btn.disabled = blocked;
        btn.setAttribute('aria-disabled', blocked ? 'true' : 'false');
    }

    // ── Individual checks ─────────────────────────────────────────────────

    // Check A — JavaScript (trivially passes if this code runs)
    function _checkJS() {
        _results.js.status = 'READY';
        _setCheckRow('js', 'READY');
    }

    // Check B — Page Visibility
    function _checkVisibility() {
        const vis = document.visibilityState;
        if (vis === 'visible') {
            _results.visibility.status = 'READY';
            _setCheckRow('visibility', 'READY');
        } else {
            _results.visibility.status = 'FAILED';
            _results.visibility.detail = 'Page is currently hidden. Please bring the assessment tab to the front.';
            _setCheckRow('visibility', 'FAILED');
            _setDetail('visibility', _results.visibility.detail, true);
        }
    }

    // Check C — Fullscreen API support
    function _checkFSAPI() {
        const apiAvailable =
            typeof document.fullscreenEnabled !== 'undefined' &&
            typeof document.documentElement.requestFullscreen === 'function';

        if (apiAvailable && document.fullscreenEnabled) {
            _results.fs_api.status = 'READY';
            _setCheckRow('fs_api', 'READY');
        } else if (apiAvailable && !document.fullscreenEnabled) {
            // API exists but disabled by document policy
            _results.fs_api.status = 'FAILED';
            _results.fs_api.detail = 'Fullscreen is disabled by your browser or system policy.';
            _setCheckRow('fs_api', 'FAILED');
            _setDetail('fs_api', _results.fs_api.detail, true);
        } else {
            // API absent
            _results.fs_api.status = 'FAILED';
            _results.fs_api.detail = 'Your browser does not support the Fullscreen API required for this assessment.';
            _setCheckRow('fs_api', 'FAILED');
            _setDetail('fs_api', _results.fs_api.detail, true);
        }
    }

    // Check D — Fullscreen entry (requires user gesture — handled by button click)
    //   This check starts as CHECKING and is updated via _requestFullscreen()

    // Check E — Secure Context
    //   Stage 6.6.2: promoted from INFORMATIONAL to REQUIRED.
    //   getUserMedia / getDisplayMedia both require window.isSecureContext === true.
    //   http://localhost satisfies this on all major browsers (XAMPP dev is safe).
    //   This check must fail clearly on plain HTTP to block assessment startup.
    function _checkSecureContext() {
        const isSecure = window.isSecureContext === true;
        if (isSecure) {
            _results.secure.status = 'READY';
            _setCheckRow('secure', 'READY');
        } else {
            _results.secure.status = 'FAILED';
            _results.secure.detail =
                'This page is not running in a secure context (HTTPS or localhost). ' +
                'Camera and screen-sharing APIs require a secure connection. ' +
                'Please access this assessment via HTTPS or localhost.';
            _setCheckRow('secure', 'FAILED');
            _setDetail('secure', _results.secure.detail, true);
        }
    }

    // Check F — Browser Capability (APIs used by Stage 6.1/6.2)
    function _checkBrowserCapability() {
        const required = [
            typeof document.addEventListener === 'function',
            typeof document.visibilityState  !== 'undefined',
            typeof document.fullscreenEnabled !== 'undefined',
            typeof fetch                      === 'function',
            typeof JSON.stringify             === 'function',
            typeof Promise                    !== 'undefined'
        ];
        const allOk = required.every(Boolean);

        if (allOk) {
            _results.browser.status = 'READY';
            _setCheckRow('browser', 'READY');
        } else {
            _results.browser.status = 'FAILED';
            _results.browser.detail = 'Your browser is missing required JavaScript APIs. Please update your browser and try again.';
            _setCheckRow('browser', 'FAILED');
            _setDetail('browser', _results.browser.detail, true);
        }
    }

    // Check G — Webcam Verification (Stage 6.6.1)
    //   Initial passive check: detects whether camera API is supported.
    //   Does NOT request permission on load. User must explicitly click "Enable Camera".
    function _checkWebcamAPI() {
        const hasAPI =
            typeof navigator.mediaDevices === 'object' &&
            navigator.mediaDevices !== null &&
            typeof navigator.mediaDevices.getUserMedia === 'function';

        if (!hasAPI) {
            _results.webcam.status = 'WARNING';
            _setCheckRow('webcam', 'UNAVAILABLE');
            _setDetail('webcam',
                'Camera API (getUserMedia) is not available in this browser. You may still proceed with the assessment.',
                false);
            const enableBtn = document.getElementById('rc-btn-camera-enable');
            if (enableBtn) {
                enableBtn.disabled = true;
                enableBtn.title = 'Camera API not supported in this browser';
            }
        } else if (CameraManager.getState() === CameraManager.STATE.ACTIVE) {
            _results.webcam.status = 'READY';
            _setCheckRow('webcam', 'ACTIVE');
            _setDetail('webcam', 'Camera is active. Preview is visible below.', false);
        } else if (CameraManager.getState() === CameraManager.STATE.DENIED) {
            _results.webcam.status = 'WARNING';
            _setCheckRow('webcam', 'DENIED');
            _setDetail('webcam', 'Camera access was denied (optional). Click "Retry Camera" or proceed.', false);
        } else if (CameraManager.getState() === CameraManager.STATE.STOPPED) {
            _results.webcam.status = 'SKIPPED';
            _setCheckRow('webcam', 'STOPPED');
            _setDetail('webcam', 'Camera is stopped. Click "Re-enable Camera" or proceed.', false);
        } else {
            _results.webcam.status = 'SKIPPED';
            _setCheckRow('webcam', 'SKIPPED');
            _setDetail('webcam', 'Click "Enable Camera" below to turn on webcam monitoring (optional).', false);
        }
    }

    // Check H — Screen-sharing Verification (Stage 6.6.4)
    //   Initial passive check: detects whether screen sharing API is supported.
    //   Does NOT request permission on load. User must explicitly click "Share Screen".
    function _checkScreenAPI() {
        const hasAPI =
            typeof navigator.mediaDevices === 'object' &&
            navigator.mediaDevices !== null &&
            typeof navigator.mediaDevices.getDisplayMedia === 'function';

        if (!hasAPI) {
            _results.screen.status = 'WARNING';
            _setCheckRow('screen', 'UNAVAILABLE');
            _setDetail('screen',
                'Screen-sharing API (getDisplayMedia) is not available in this browser. You may still proceed with the assessment.',
                false);
            const enableBtn = document.getElementById('rc-btn-screen-enable');
            if (enableBtn) {
                enableBtn.disabled = true;
                enableBtn.title = 'Screen sharing API not supported in this browser';
            }
        } else if (ScreenShareManager.getState() === ScreenShareManager.STATE.ACTIVE) {
            _results.screen.status = 'READY';
            _setCheckRow('screen', 'ACTIVE');
            _setDetail('screen', 'Screen sharing is active.', false);
        } else if (ScreenShareManager.getState() === ScreenShareManager.STATE.DENIED) {
            _results.screen.status = 'WARNING';
            _setCheckRow('screen', 'DENIED');
            _setDetail('screen', 'Screen sharing was cancelled or denied (optional). Click "Retry Screen Share" or proceed.', false);
        } else if (ScreenShareManager.getState() === ScreenShareManager.STATE.STOPPED) {
            _results.screen.status = 'SKIPPED';
            _setCheckRow('screen', 'STOPPED');
            _setDetail('screen', 'Screen sharing is stopped. Click "Re-share Screen" or proceed.', false);
        } else {
            _results.screen.status = 'SKIPPED';
            _setCheckRow('screen', 'SKIPPED');
            _setDetail('screen', 'Click "Share Screen" below to enable screen sharing (optional).', false);
        }
    }

    // ── Fullscreen request (user gesture required) ────────────────────────
    function _requestFullscreen() {
        const btn = document.getElementById('rc-btn-fullscreen');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Requesting…';
        }

        if (_results.fs_api.status !== 'READY') {
            _results.fs_entry.status = 'FAILED';
            _results.fs_entry.detail = 'Fullscreen API is not available. Cannot enter fullscreen.';
            _setCheckRow('fs_entry', 'FAILED');
            _setDetail('fs_entry', _results.fs_entry.detail, true);
            _evaluateOverall();
            if (btn) { btn.disabled = false; btn.textContent = 'Retry Fullscreen'; }
            return;
        }

        document.documentElement.requestFullscreen({ navigationUI: 'hide' })
            .then(() => {
                // Confirm fullscreen was actually entered
                if (document.fullscreenElement) {
                    _results.fs_entry.status = 'READY';
                    _setCheckRow('fs_entry', 'READY');
                    _setDetail('fs_entry', '', false);
                    if (btn) btn.style.display = 'none';

                    _logReadinessEvent('FULLSCREEN_READY', {
                        source:      'readiness_check',
                        check:       'fullscreen_entry',
                        status:      'ready',
                        description: 'Fullscreen successfully entered during readiness check'
                    });
                } else {
                    _onFullscreenFailed('Fullscreen request resolved but fullscreen was not actually entered.');
                }
                _evaluateOverall();
            })
            .catch(err => {
                _onFullscreenFailed('Fullscreen request was denied or failed: ' + (err.message || 'unknown error'));
                _evaluateOverall();
                if (btn) { btn.disabled = false; btn.textContent = 'Retry Fullscreen'; }
            });
    }

    function _onFullscreenFailed(reason) {
        _results.fs_entry.status = 'FAILED';
        _results.fs_entry.detail = reason;
        _setCheckRow('fs_entry', 'FAILED');
        _setDetail('fs_entry',
            'Fullscreen could not be enabled. Please allow fullscreen access and try again.', true);

        _logReadinessEvent('FULLSCREEN_FAILED', {
            source:      'readiness_check',
            check:       'fullscreen_entry',
            status:      'failed',
            reason:      'Fullscreen request was rejected or not confirmed'
        });
    }

    // ── Overall state evaluator ───────────────────────────────────────────
    function _evaluateOverall() {
        const requiredChecks = Object.entries(_results).filter(
            ([key]) => _classification[key] === CLASSIFICATION.REQUIRED
        );

        const anyChecking = requiredChecks.some(([, r]) => r.status === 'CHECKING');
        if (anyChecking) {
            _state = STATE.CHECKING;
            _showOverallStatus(_state);
            _updateStartButton();
            return;
        }

        const anyFailed = requiredChecks.some(([, r]) => r.status === 'FAILED');
        if (anyFailed) {
            _state = STATE.BLOCKED;
            _showOverallStatus(_state);
            _updateStartButton();

            _logReadinessEvent('PROCTORING_NOT_READY', {
                source:      'readiness_check',
                failed_checks: requiredChecks
                    .filter(([, r]) => r.status === 'FAILED')
                    .map(([key]) => key)
            });
            return;
        }

        // All required checks passed
        const hasWarning = Object.values(_results).some(r => r.status === 'WARNING');
        _state = hasWarning ? STATE.READY_WARNING : STATE.READY;
        _showOverallStatus(_state);
        _updateStartButton();
    }

    // ── Camera state change listener (Stage 6.6.1) ───────────────────────
    function _onCameraStateChange(camState, userMsg) {
        if (camState === CameraManager.STATE.ACTIVE) {
            _results.webcam.status = 'READY';
            _setCheckRow('webcam', 'ACTIVE');
            _setDetail('webcam', userMsg || 'Camera is active. Preview is visible below.', false);
        } else if (camState === CameraManager.STATE.DENIED) {
            _results.webcam.status = 'WARNING';
            _setCheckRow('webcam', 'DENIED');
            _setDetail('webcam', userMsg || 'Camera permission was denied (optional).', false);
        } else if (camState === CameraManager.STATE.UNAVAILABLE) {
            _results.webcam.status = 'WARNING';
            _setCheckRow('webcam', 'UNAVAILABLE');
            _setDetail('webcam', userMsg || 'No camera detected on this system (optional).', false);
        } else if (camState === CameraManager.STATE.ERROR) {
            _results.webcam.status = 'WARNING';
            _setCheckRow('webcam', 'WARNING');
            _setDetail('webcam', userMsg || 'Camera error encountered (optional).', false);
        } else if (camState === CameraManager.STATE.STOPPED) {
            _results.webcam.status = 'SKIPPED';
            _setCheckRow('webcam', 'STOPPED');
            _setDetail('webcam', userMsg || 'Camera is stopped.', false);
        } else {
            _results.webcam.status = 'SKIPPED';
            _setCheckRow('webcam', 'SKIPPED');
            _setDetail('webcam', userMsg || 'Click "Enable Camera" below to turn on webcam monitoring (optional).', false);
        }
        _evaluateOverall();
    }

    // ── Screen-sharing state change listener (Stage 6.6.4) ────────────────
    function _onScreenStateChange(screenState, userMsg) {
        if (screenState === ScreenShareManager.STATE.ACTIVE) {
            _results.screen.status = 'READY';
            _setCheckRow('screen', 'ACTIVE');
            _setDetail('screen', userMsg || 'Screen sharing is active.', false);
        } else if (screenState === ScreenShareManager.STATE.DENIED) {
            _results.screen.status = 'WARNING';
            _setCheckRow('screen', 'DENIED');
            _setDetail('screen', userMsg || 'Screen sharing was cancelled or denied (optional).', false);
        } else if (screenState === ScreenShareManager.STATE.UNAVAILABLE) {
            _results.screen.status = 'WARNING';
            _setCheckRow('screen', 'UNAVAILABLE');
            _setDetail('screen', userMsg || 'Screen sharing is not supported in this browser (optional).', false);
        } else if (screenState === ScreenShareManager.STATE.ERROR) {
            _results.screen.status = 'WARNING';
            _setCheckRow('screen', 'WARNING');
            _setDetail('screen', userMsg || 'Screen sharing error encountered (optional).', false);
        } else if (screenState === ScreenShareManager.STATE.STOPPED) {
            _results.screen.status = 'SKIPPED';
            _setCheckRow('screen', 'STOPPED');
            _setDetail('screen', userMsg || 'Screen sharing is stopped.', false);
        } else {
            _results.screen.status = 'SKIPPED';
            _setCheckRow('screen', 'SKIPPED');
            _setDetail('screen', userMsg || 'Click "Share Screen" below to enable screen sharing (optional).', false);
        }
        _evaluateOverall();
    }

    // ── Run all passive checks ────────────────────────────────────────────
    function _runPassiveChecks() {
        _checkJS();
        _checkVisibility();
        _checkFSAPI();
        _checkSecureContext();
        _checkBrowserCapability();
        _checkWebcamAPI();   // Stage 6.6.1 — passive check (no auto prompt)
        _checkScreenAPI();   // Stage 6.6.4 — passive check (no auto prompt)
        // fs_entry stays CHECKING until user clicks Enable Fullscreen
        _evaluateOverall();
    }

    // ── Start assessment (readiness gating) ───────────────────────────────
    function _beginAssessment() {
        if (_state === STATE.BLOCKED || _state === STATE.CHECKING) return;

        // Stage 6.6.1: Attach floating PIP during active assessment if camera was enabled
        CameraManager.attachPIP();

        // Stage 6.6.4: Attach in-test screen-sharing indicator if active
        ScreenShareManager.attachIndicator();

        // Log readiness before hiding the screen
        _logReadinessEvent('PROCTORING_READY', {
            source:               'readiness_check',
            overall_status:       _state,
            camera_active:        CameraManager.isActive(),
            screen_share_active:  ScreenShareManager.isActive(),
            description:          'All required readiness checks passed'
        });

        // Hide the readiness overlay — reveal loading overlay
        const overlay = document.getElementById('rc-overlay');
        if (overlay) {
            overlay.style.opacity = '0';
            setTimeout(() => { overlay.style.display = 'none'; }, 300);
        }

        // Hand off to the assessment engine callback
        if (typeof _onSuccess === 'function') {
            _onSuccess();
        }
    }

    // ── Public API ────────────────────────────────────────────────────────
    return {

        /**
         * init(sessionId, apiBase, onSuccess)
         *
         * @param {number}   sessionId  — existing test_sessions.id
         * @param {string}   apiBase    — e.g. '../backend/assessment/'
         * @param {Function} onSuccess  — called when candidate may begin (all REQUIRED checks pass)
         */
        init: function (sessionId, apiBase, onSuccess) {
            _sessionId = sessionId;
            _apiBase   = apiBase;
            _onSuccess = onSuccess;

            _showOverallStatus(STATE.CHECKING);

            // Wire buttons & navigation cleanup
            const fsBtn     = document.getElementById('rc-btn-fullscreen');
            const startBtn  = document.getElementById('rc-btn-start');
            const cancelBtn = document.getElementById('rc-btn-cancel') ||
                              (typeof document.querySelector === 'function' ? document.querySelector('.rc-btn-cancel') : null);
            const brandLink = document.getElementById('test-topbar-brand') ||
                              (typeof document.querySelector === 'function' ? document.querySelector('.test-topbar-brand') : null);

            if (fsBtn) {
                fsBtn.addEventListener('click', () => _requestFullscreen(), { once: false });
            }

            if (startBtn) {
                startBtn.addEventListener('click', () => _beginAssessment());
            }

            if (cancelBtn && typeof cancelBtn.addEventListener === 'function') {
                cancelBtn.addEventListener('click', () => {
                    CameraManager.cleanup();
                    ScreenShareManager.cleanup();
                });
            }

            if (brandLink && typeof brandLink.addEventListener === 'function') {
                brandLink.addEventListener('click', () => {
                    CameraManager.cleanup();
                    ScreenShareManager.cleanup();
                });
            }

            // Wire CameraManager (Stage 6.6.1)
            CameraManager.init(_sessionId, _apiBase, (camState, userMsg) => {
                _onCameraStateChange(camState, userMsg);
            });

            // Wire ScreenShareManager (Stage 6.6.4)
            ScreenShareManager.init(_sessionId, _apiBase, (screenState, userMsg) => {
                _onScreenStateChange(screenState, userMsg);
            });

            // Run non-gesture checks immediately
            _runPassiveChecks();
        }
    };

})();


/* =========================================================================
   PART 2 — PROCTORING ENGINE  (Stage 6.4 Enforcement & Stage 6.5 Restrictions)
   ========================================================================= */

const ProctoringEngine = (function () {

    // ── Internal Enforcement State Machine (Stage 6.4) ──────────────────────
    const STATE = {
        INACTIVE:                  'INACTIVE',
        FOCUSED:                   'FOCUSED',
        FOCUS_LOST:                'FOCUS_LOST',
        FULLSCREEN_LOST:           'FULLSCREEN_LOST',
        FOCUS_AND_FULLSCREEN_LOST: 'FOCUS_AND_FULLSCREEN_LOST',
        RECOVERING:                'RECOVERING',
        STOPPED:                   'STOPPED',
        ERROR:                     'ERROR'
    };

    // ── Centralised Browser Restriction Policy Config (Stage 6.5) ────────────
    const BrowserRestrictionConfig = {
        contextMenu:         true,
        copy:                true,
        cut:                 true,
        paste:               true,
        selectAll:           true,
        dragDrop:            true,
        print:               true,
        savePage:            true,
        navigationShortcuts: true,
        beforeUnload:        true
    };

    // ── Private state ────────────────────────────────────────────────────────
    let _sessionId            = null;
    let _apiBase              = null;
    let _isActive             = false;
    let _statusEl             = null;
    let _warnBannerEl         = null;
    let _enfOverlayEl        = null;

    let _enforcementState     = STATE.INACTIVE;
    let _lastVisibilityState = document.visibilityState;
    let _lastFullscreenState = !!document.fullscreenElement;

    // Stage 6.5 Restriction Layer state
    let _restrictionState      = 'DISABLED'; // DISABLED | ACTIVE | STOPPED | ERROR
    let _toastContainerEl      = null;
    let _lastActionTimestamps = {};         // { actionName: timestampMs }
    const LOG_COOLDOWN_MS      = 2000;       // 2 s event logging & toast throttle per action

    // All permitted event types (Stage 6.1 + 6.2 + 6.3 + 6.4 + 6.5 + 6.6.3 events)
    const VALID_EVENT_TYPES = new Set([
        'PROCTORING_STARTED',
        'TAB_SWITCH',
        'WINDOW_HIDDEN',
        'FULLSCREEN_ENTER',
        'FULLSCREEN_EXIT',
        'PROCTORING_STOPPED',
        'PROCTORING_ERROR',
        // Stage 6.3 readiness additions
        'PROCTORING_READY',
        'PROCTORING_NOT_READY',
        'FULLSCREEN_READY',
        'FULLSCREEN_FAILED',
        // Stage 6.4 enforcement & recovery additions
        'FOCUS_LOST',
        'FOCUS_RESTORED',
        'FULLSCREEN_LOST',
        'FULLSCREEN_RESTORED',
        'FULLSCREEN_ENFORCEMENT',
        // Stage 6.5 browser restriction additions
        'BROWSER_RESTRICTION',
        // Stage 6.6.3 media and device monitoring additions
        'WEBCAM_STARTED',
        'WEBCAM_STOPPED',
        'WEBCAM_DENIED',
        'WEBCAM_ERROR',
        'SCREEN_SHARE_STARTED',
        'SCREEN_SHARE_STOPPED',
        'SCREEN_SHARE_DENIED',
        'SCREEN_SHARE_ERROR'
    ]);

    const MEDIA_EVENT_TYPES = new Set([
        'WEBCAM_STARTED',
        'WEBCAM_STOPPED',
        'WEBCAM_DENIED',
        'WEBCAM_ERROR',
        'SCREEN_SHARE_STARTED',
        'SCREEN_SHARE_STOPPED',
        'SCREEN_SHARE_DENIED',
        'SCREEN_SHARE_ERROR'
    ]);

    const MAX_DETAIL_LENGTH = 1024;

    // ── Browser context helper ────────────────────────────────────────────────
    function _safeContext() {
        try {
            return {
                user_agent:   navigator.userAgent   || null,
                platform:     navigator.platform    || null,
                language:     navigator.language    || null,
                screen_w:     screen.width          || null,
                screen_h:     screen.height         || null,
                viewport_w:   window.innerWidth     || null,
                viewport_h:   window.innerHeight    || null,
                visibility:   document.visibilityState,
                fullscreen:   !!document.fullscreenElement,
                enforcement:  _enforcementState,
                restriction:  _restrictionState,
                client_ts_ms: Date.now()
            };
        } catch (e) {
            return { error: 'context_unavailable' };
        }
    }

    // ── Core event logger ─────────────────────────────────────────────────────
    function _logEvent(eventType, detailObj = {}) {
        if (!_sessionId || !_apiBase) return;
        if (!_isActive && eventType !== 'PROCTORING_ERROR' && !MEDIA_EVENT_TYPES.has(eventType)) return;

        if (!VALID_EVENT_TYPES.has(eventType)) {
            console.warn('ProctoringEngine: unknown event type', eventType);
            return;
        }

        let detailStr;
        try {
            detailStr = JSON.stringify(detailObj);
        } catch (e) {
            detailStr = JSON.stringify({ error: 'detail_serialisation_failed' });
        }

        if (detailStr.length > MAX_DETAIL_LENGTH) {
            detailStr = JSON.stringify({ error: 'detail_too_large', truncated: true });
        }

        fetch(_apiBase + 'log_proctoring_event.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({
                session_id:   _sessionId,
                event_type:   eventType,
                event_detail: detailStr
            })
        }).catch(err => console.warn('ProctoringEngine: network error logging event', eventType, err));
    }

    // ── Status indicator ──────────────────────────────────────────────────────
    function _updateStatus(state) {
        if (!_statusEl) return;
        _statusEl.className = 'proctoring-status';

        const stateMap = {
            STARTING: { dot: 'proc-starting', label: 'Proctoring Starting' },
            ACTIVE:   { dot: 'proc-active',   label: 'Proctoring Active'   },
            WARNING:  { dot: 'proc-warning',  label: 'Proctoring Warning', extra: 'status-warning' },
            STOPPED:  { dot: 'proc-stopped',  label: 'Proctoring Stopped'  },
            ERROR:    { dot: 'proc-error',    label: 'Proctoring Error'    }
        };

        const cfg = stateMap[state];
        if (!cfg) return;

        _statusEl.innerHTML = `<span class="proc-dot ${cfg.dot}"></span> ${cfg.label}`;
        if (cfg.extra) _statusEl.classList.add(cfg.extra);
    }

    // ── Fullscreen warning banner (Stage 6.1 legacy helper) ───────────────────
    function _ensureWarnBanner() {
        if (_warnBannerEl) return;
        _warnBannerEl = document.createElement('div');
        _warnBannerEl.id        = 'proc-fullscreen-warn';
        _warnBannerEl.className = 'proc-fs-warn-banner';
        _warnBannerEl.setAttribute('role', 'alert');
        _warnBannerEl.innerHTML =
            '⚠️ Please remain in fullscreen mode during the assessment. ' +
            '<button class="proc-fs-warn-dismiss" id="proc-fs-warn-dismiss-btn" ' +
            'aria-label="Dismiss fullscreen warning">✕</button>';
        document.body.appendChild(_warnBannerEl);
        document.getElementById('proc-fs-warn-dismiss-btn')
            .addEventListener('click', () => _hideWarnBanner());
    }

    function _showWarnBanner() { _ensureWarnBanner(); _warnBannerEl.style.display = 'flex'; }
    function _hideWarnBanner() { if (_warnBannerEl) _warnBannerEl.style.display = 'none'; }

    // ── Stage 6.4 Enforcement Overlay Management ──────────────────────────────
    function _ensureEnforcementOverlay() {
        if (_enfOverlayEl) return;

        _enfOverlayEl = document.createElement('div');
        _enfOverlayEl.id = 'proc-enf-overlay';
        _enfOverlayEl.className = 'proc-enf-overlay';
        _enfOverlayEl.setAttribute('role', 'dialog');
        _enfOverlayEl.setAttribute('aria-modal', 'true');
        _enfOverlayEl.setAttribute('aria-labelledby', 'proc-enf-title');
        _enfOverlayEl.setAttribute('aria-describedby', 'proc-enf-desc');

        _enfOverlayEl.innerHTML = `
            <div class="proc-enf-card">
                <div class="proc-enf-icon-wrap" id="proc-enf-icon">⚠️</div>
                <h3 class="proc-enf-title" id="proc-enf-title">Assessment Access Restricted</h3>
                <span class="proc-enf-subtitle" id="proc-enf-subtitle">Restricted State</span>
                <p class="proc-enf-desc" id="proc-enf-desc">
                    Please restore browser requirements to continue your assessment.
                </p>
                <div class="proc-enf-action">
                    <button type="button" class="proc-enf-btn" id="proc-enf-btn">
                        <span>⛶</span> Restore Assessment
                    </button>
                </div>
                <div class="proc-enf-error" id="proc-enf-error"></div>
            </div>
        `;

        document.body.appendChild(_enfOverlayEl);

        const btn = document.getElementById('proc-enf-btn');
        if (btn) {
            btn.addEventListener('click', _handleRecoveryClick);
        }
    }

    function _showEnforcementOverlay(state) {
        _ensureEnforcementOverlay();

        const titleEl = document.getElementById('proc-enf-title');
        const subEl   = document.getElementById('proc-enf-subtitle');
        const descEl  = document.getElementById('proc-enf-desc');
        const btnEl   = document.getElementById('proc-enf-btn');
        const iconEl  = document.getElementById('proc-enf-icon');
        const errorEl = document.getElementById('proc-enf-error');

        if (errorEl) errorEl.style.display = 'none';
        if (btnEl) btnEl.disabled = false;

        if (state === STATE.FOCUS_LOST) {
            if (iconEl)  iconEl.textContent  = '👁️';
            if (titleEl) titleEl.textContent = '⚠ Assessment Focus Lost';
            if (subEl)   subEl.textContent   = 'Focus Lost';
            if (descEl)  descEl.textContent  = 'Please return to the assessment window. Your assessment is currently restricted until focus is restored.';
            if (btnEl) {
                btnEl.innerHTML = '<span>👁️</span> Return to Assessment';
                btnEl.style.display = 'inline-flex';
            }
        } else if (state === STATE.FULLSCREEN_LOST) {
            if (iconEl)  iconEl.textContent  = '🖥️';
            if (titleEl) titleEl.textContent = '⚠ Fullscreen Required';
            if (subEl)   subEl.textContent   = 'Fullscreen Lost';
            if (descEl)  descEl.textContent  = 'You have exited fullscreen mode. Return to fullscreen to continue the assessment.';
            if (btnEl) {
                btnEl.innerHTML = '<span>⛶</span> Re-enter Fullscreen';
                btnEl.style.display = 'inline-flex';
            }
        } else if (state === STATE.FOCUS_AND_FULLSCREEN_LOST) {
            if (iconEl)  iconEl.textContent  = '⚠️';
            if (titleEl) titleEl.textContent = '⚠ Assessment Access Restricted';
            if (subEl)   subEl.textContent   = 'Focus & Fullscreen Lost';
            if (descEl)  descEl.textContent  = 'Return to this assessment window and restore fullscreen to continue.';
            if (btnEl) {
                btnEl.innerHTML = '<span>⛶</span> Restore Assessment';
                btnEl.style.display = 'inline-flex';
            }
        }

        _enfOverlayEl.style.display = 'flex';
    }

    function _hideEnforcementOverlay() {
        if (_enfOverlayEl) {
            _enfOverlayEl.style.display = 'none';
        }
    }

    // ── Recovery Action Handler (Stage 6.4) ──────────────────────────────────
    function _handleRecoveryClick() {
        if (!_isActive) return;

        const btnEl   = document.getElementById('proc-enf-btn');
        const errorEl = document.getElementById('proc-enf-error');
        if (errorEl) errorEl.style.display = 'none';

        const needsFullscreen = (!document.fullscreenElement);

        if (needsFullscreen) {
            if (btnEl) {
                btnEl.disabled = true;
                btnEl.innerHTML = '<span>⛶</span> Requesting Fullscreen…';
            }

            _enforcementState = STATE.RECOVERING;

            document.documentElement.requestFullscreen({ navigationUI: 'hide' })
                .then(() => {
                    if (document.fullscreenElement) {
                        _evaluateEnforcementState('recovery_click');
                    } else {
                        _showRecoveryError('Fullscreen request resolved but fullscreen was not actually entered. Please try again.');
                    }
                })
                .catch(err => {
                    _showRecoveryError('Fullscreen request failed: ' + (err.message || 'Access denied') + '. Please try again.');
                });
        } else {
            // Already in fullscreen — focus check
            if (document.visibilityState === 'visible') {
                _evaluateEnforcementState('recovery_click');
            } else {
                _showRecoveryError('Please switch back to the assessment tab/window to restore focus.');
            }
        }
    }

    function _showRecoveryError(msg) {
        const btnEl   = document.getElementById('proc-enf-btn');
        const errorEl = document.getElementById('proc-enf-error');
        if (errorEl) {
            errorEl.textContent = msg;
            errorEl.style.display = 'block';
        }
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = '<span>⛶</span> Retry Fullscreen';
        }
    }

    // ── Enforcement State Machine Evaluator (Stage 6.4) ───────────────────────
    function _evaluateEnforcementState(triggerSource) {
        if (!_isActive) return;

        const isVisible    = (document.visibilityState === 'visible');
        const isFullscreen = !!document.fullscreenElement;

        let targetState;
        if (isVisible && isFullscreen) {
            targetState = STATE.FOCUSED;
        } else if (!isVisible && isFullscreen) {
            targetState = STATE.FOCUS_LOST;
        } else if (isVisible && !isFullscreen) {
            targetState = STATE.FULLSCREEN_LOST;
        } else {
            targetState = STATE.FOCUS_AND_FULLSCREEN_LOST;
        }

        const visChanged   = (isVisible !== (_lastVisibilityState === 'visible'));
        const fsChanged    = (isFullscreen !== _lastFullscreenState);
        const stateChanged = (targetState !== _enforcementState);

        // Duplicate transition protection: skip if no actual state or API change occurred
        if (!stateChanged && !visChanged && !fsChanged) {
            return;
        }

        const prevState = _enforcementState;
        const prevVis   = _lastVisibilityState;
        const prevFs    = _lastFullscreenState;

        // Update internal baseline states
        _lastVisibilityState = document.visibilityState;
        _lastFullscreenState = isFullscreen;
        _enforcementState    = targetState;

        // 1. Log underlying browser lifecycle events (Stage 6.1 / 6.2 compatibility)
        if (prevVis !== 'hidden' && !isVisible) {
            _logEvent('WINDOW_HIDDEN', {
                source:           triggerSource || 'visibilitychange',
                visibility_state: 'hidden',
                fullscreen:       isFullscreen,
                description:      'Assessment page became hidden or tab switched'
            });
        }

        if (prevFs && !isFullscreen) {
            _logEvent('FULLSCREEN_EXIT', {
                source:           triggerSource || 'fullscreenchange',
                fullscreen:       false,
                visibility_state: document.visibilityState,
                description:      'Student exited fullscreen mode'
            });
        } else if (!prevFs && isFullscreen) {
            _logEvent('FULLSCREEN_ENTER', {
                source:      triggerSource || 'fullscreenchange',
                fullscreen:  true,
                description: 'Student entered fullscreen mode'
            });
        }

        // 2. Log Stage 6.4 Enforcement & Recovery events
        if (targetState === STATE.FOCUSED && prevState !== STATE.FOCUSED && prevState !== STATE.INACTIVE) {
            if (prevState === STATE.FOCUS_LOST || prevState === STATE.FOCUS_AND_FULLSCREEN_LOST) {
                _logEvent('FOCUS_RESTORED', {
                    source:           'focus_enforcement',
                    state:            'FOCUSED',
                    visibility_state: 'visible',
                    fullscreen:       true,
                    description:      'Assessment focus restored'
                });
            }
            if (prevState === STATE.FULLSCREEN_LOST || prevState === STATE.FOCUS_AND_FULLSCREEN_LOST || prevState === STATE.RECOVERING) {
                _logEvent('FULLSCREEN_RESTORED', {
                    source:           'fullscreen_enforcement',
                    state:            'FOCUSED',
                    visibility_state: 'visible',
                    fullscreen:       true,
                    description:      'Fullscreen restored'
                });
            }
        } else if (targetState === STATE.FOCUS_LOST && prevState !== STATE.FOCUS_LOST && prevState !== STATE.FOCUS_AND_FULLSCREEN_LOST) {
            _logEvent('FOCUS_LOST', {
                source:           'focus_enforcement',
                state:            'FOCUS_LOST',
                visibility_state: 'hidden',
                fullscreen:       isFullscreen,
                description:      'Assessment page lost focus'
            });
        } else if (targetState === STATE.FULLSCREEN_LOST && prevState !== STATE.FULLSCREEN_LOST && prevState !== STATE.FOCUS_AND_FULLSCREEN_LOST) {
            _logEvent('FULLSCREEN_LOST', {
                source:           'fullscreen_enforcement',
                state:            'FULLSCREEN_LOST',
                visibility_state: 'visible',
                fullscreen:       false,
                description:      'Candidate exited fullscreen during assessment'
            });
        } else if (targetState === STATE.FOCUS_AND_FULLSCREEN_LOST && prevState !== STATE.FOCUS_AND_FULLSCREEN_LOST) {
            if (prevState !== STATE.FOCUS_LOST) {
                _logEvent('FOCUS_LOST', {
                    source:           'focus_enforcement',
                    state:            'FOCUS_LOST',
                    visibility_state: 'hidden',
                    fullscreen:       false,
                    description:      'Assessment page lost focus'
                });
            }
            if (prevState !== STATE.FULLSCREEN_LOST) {
                _logEvent('FULLSCREEN_LOST', {
                    source:           'fullscreen_enforcement',
                    state:            'FULLSCREEN_LOST',
                    visibility_state: 'hidden',
                    fullscreen:       false,
                    description:      'Candidate exited fullscreen during assessment'
                });
            }
        }

        // 3. Update status indicator & Enforcement UI
        if (targetState === STATE.FOCUSED) {
            _updateStatus('ACTIVE');
            _hideWarnBanner();
            _hideEnforcementOverlay();
        } else {
            _updateStatus('WARNING');
            _showEnforcementOverlay(targetState);
        }
    }

    // ── Visibility & Fullscreen Event Handlers ───────────────────────────────
    function _handleVisibilityChange() {
        if (!_isActive) return;
        _evaluateEnforcementState('visibilitychange');
    }

    function _handleFullscreenChange() {
        if (!_isActive) return;
        _evaluateEnforcementState('fullscreenchange');
    }

    // ── Stage 6.5 Browser Restriction Helpers & Event Handlers ────────────────
    function _ensureToastContainer() {
        if (_toastContainerEl) return;
        _toastContainerEl = document.createElement('div');
        _toastContainerEl.id = 'proc-toast-container';
        _toastContainerEl.className = 'proc-toast-container';
        _toastContainerEl.setAttribute('aria-live', 'polite');
        document.body.appendChild(_toastContainerEl);
    }

    function _showRestrictionToast(action, msg) {
        _ensureToastContainer();

        const toast = document.createElement('div');
        toast.className = 'proc-toast';
        toast.innerHTML = `
            <span class="proc-toast-icon">🚫</span>
            <span class="proc-toast-msg">${msg}</span>
        `;
        _toastContainerEl.appendChild(toast);

        setTimeout(() => {
            if (toast.parentNode) {
                toast.style.opacity = '0';
                toast.style.transition = 'opacity 0.3s ease';
                setTimeout(() => {
                    if (toast.parentNode) toast.parentNode.removeChild(toast);
                }, 300);
            }
        }, 2500);
    }

    function _handleRestrictedAction(action, method, descriptionText) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;

        const now = Date.now();
        const lastTs = _lastActionTimestamps[action] || 0;
        const isThrottled = (now - lastTs < LOG_COOLDOWN_MS);

        _lastActionTimestamps[action] = now;

        if (!isThrottled) {
            _logEvent('BROWSER_RESTRICTION', {
                source:      'browser_restriction',
                action:      action,
                method:      method,
                blocked:     true,
                description: descriptionText || (action + ' action was blocked during assessment')
            });

            const msgs = {
                'CONTEXT_MENU': 'Right-click context menu is disabled during the assessment.',
                'COPY':         'Copying is disabled during the assessment.',
                'CUT':          'Cut action is disabled during the assessment.',
                'PASTE':        'Pasting is disabled during the assessment.',
                'SELECT_ALL':   'Select All shortcut is disabled during the assessment.',
                'DRAG_DROP':    'Drag and drop is disabled during the assessment.',
                'PRINT':        'Printing is disabled during the assessment.',
                'SAVE':         'Saving page is disabled during the assessment.',
                'NAVIGATION':   'Page refresh and navigation shortcuts are disabled during the assessment.'
            };
            _showRestrictionToast(action, msgs[action] || (action + ' is disabled during assessment.'));
        }
    }

    // Centralised Keyboard Shortcut Interception
    function _handleKeyDown(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;

        const key = e.key ? e.key.toLowerCase() : '';
        const ctrlOrCmd = (e.ctrlKey || e.metaKey);

        // DO NOT block Escape! Escape triggers browser fullscreen exit, which feeds into Stage 6.4 enforcement.
        if (key === 'escape' || e.code === 'Escape') {
            return;
        }

        // F5 refresh
        if (key === 'f5' || e.code === 'F5') {
            if (BrowserRestrictionConfig.navigationShortcuts) {
                e.preventDefault();
                e.stopPropagation();
                _handleRestrictedAction('NAVIGATION', 'keyboard', 'F5 refresh shortcut was blocked');
                return;
            }
        }

        if (ctrlOrCmd) {
            // Ctrl+C / Cmd+C -> COPY
            if (key === 'c') {
                if (BrowserRestrictionConfig.copy) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('COPY', 'keyboard', 'Copy shortcut (Ctrl/Cmd+C) was blocked');
                    return;
                }
            }
            // Ctrl+X / Cmd+X -> CUT
            if (key === 'x') {
                if (BrowserRestrictionConfig.cut) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('CUT', 'keyboard', 'Cut shortcut (Ctrl/Cmd+X) was blocked');
                    return;
                }
            }
            // Ctrl+V / Cmd+V -> PASTE
            if (key === 'v') {
                if (BrowserRestrictionConfig.paste) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('PASTE', 'keyboard', 'Paste shortcut (Ctrl/Cmd+V) was blocked');
                    return;
                }
            }
            // Ctrl+A / Cmd+A -> SELECT_ALL
            if (key === 'a') {
                if (BrowserRestrictionConfig.selectAll) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('SELECT_ALL', 'keyboard', 'Select All shortcut (Ctrl/Cmd+A) was blocked');
                    return;
                }
            }
            // Ctrl+P / Cmd+P -> PRINT
            if (key === 'p') {
                if (BrowserRestrictionConfig.print) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('PRINT', 'keyboard', 'Print shortcut (Ctrl/Cmd+P) was blocked');
                    return;
                }
            }
            // Ctrl+S / Cmd+S -> SAVE
            if (key === 's') {
                if (BrowserRestrictionConfig.savePage) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('SAVE', 'keyboard', 'Save shortcut (Ctrl/Cmd+S) was blocked');
                    return;
                }
            }
            // Ctrl+R / Cmd+R -> NAVIGATION
            if (key === 'r') {
                if (BrowserRestrictionConfig.navigationShortcuts) {
                    e.preventDefault();
                    e.stopPropagation();
                    _handleRestrictedAction('NAVIGATION', 'keyboard', 'Refresh shortcut (Ctrl/Cmd+R) was blocked');
                    return;
                }
            }
        }

        // Alt+Left / Alt+Right -> NAVIGATION
        if (e.altKey && (key === 'arrowleft' || key === 'arrowright')) {
            if (BrowserRestrictionConfig.navigationShortcuts) {
                e.preventDefault();
                e.stopPropagation();
                _handleRestrictedAction('NAVIGATION', 'keyboard', 'History navigation shortcut (Alt+Arrow) was blocked');
                return;
            }
        }
    }

    // DOM Event Handlers
    function _handleContextMenu(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.contextMenu) {
            e.preventDefault();
            _handleRestrictedAction('CONTEXT_MENU', 'pointer', 'Right-click context menu was blocked');
        }
    }

    function _handleCopy(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.copy) {
            e.preventDefault();
            _handleRestrictedAction('COPY', 'event', 'Copy event was blocked');
        }
    }

    function _handleCut(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.cut) {
            e.preventDefault();
            _handleRestrictedAction('CUT', 'event', 'Cut event was blocked');
        }
    }

    function _handlePaste(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.paste) {
            e.preventDefault();
            _handleRestrictedAction('PASTE', 'event', 'Paste event was blocked');
        }
    }

    function _handleDragStart(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.dragDrop) {
            e.preventDefault();
            _handleRestrictedAction('DRAG_DROP', 'pointer', 'Drag operation was blocked');
        }
    }

    function _handleDrop(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.dragDrop) {
            e.preventDefault();
        }
    }

    function _handleBeforePrint(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.print) {
            _handleRestrictedAction('PRINT', 'browser', 'Browser beforeprint event intercepted');
        }
    }

    function _handleBeforeUnload(e) {
        if (!_isActive || _restrictionState !== 'ACTIVE') return;
        if (BrowserRestrictionConfig.beforeUnload) {
            e.preventDefault();
            e.returnValue = 'An assessment is currently in progress. Leaving this page may affect your submission.';
            return e.returnValue;
        }
    }

    // Enable / Disable Lifecycle
    function _enableRestrictions() {
        if (_restrictionState === 'ACTIVE') return;
        _restrictionState = 'ACTIVE';

        document.addEventListener('keydown',     _handleKeyDown,     true);
        document.addEventListener('contextmenu', _handleContextMenu, true);
        document.addEventListener('copy',        _handleCopy,        true);
        document.addEventListener('cut',         _handleCut,         true);
        document.addEventListener('paste',        _handlePaste,       true);
        document.addEventListener('dragstart',    _handleDragStart,   true);
        document.addEventListener('drop',         _handleDrop,        true);
        window.addEventListener('beforeprint',    _handleBeforePrint, true);
        window.addEventListener('beforeunload',   _handleBeforeUnload);
    }

    function _disableRestrictions() {
        if (_restrictionState === 'STOPPED' || _restrictionState === 'DISABLED') return;
        _restrictionState = 'STOPPED';

        document.removeEventListener('keydown',     _handleKeyDown,     true);
        document.removeEventListener('contextmenu', _handleContextMenu, true);
        document.removeEventListener('copy',        _handleCopy,        true);
        document.removeEventListener('cut',         _handleCut,         true);
        document.removeEventListener('paste',        _handlePaste,       true);
        document.removeEventListener('dragstart',    _handleDragStart,   true);
        document.removeEventListener('drop',         _handleDrop,        true);
        window.removeEventListener('beforeprint',    _handleBeforePrint, true);
        window.removeEventListener('beforeunload',   _handleBeforeUnload);

        if (_toastContainerEl) {
            _toastContainerEl.innerHTML = '';
        }
    }

    // ── Public API ────────────────────────────────────────────────────────────
    return {

        /**
         * init(sessionId, apiBase)
         * Called exactly once — after readiness completes and questions begin loading.
         */
        init: function (sessionId, apiBase) {
            _sessionId = sessionId;
            _apiBase   = apiBase;

            // Baseline state capture
            _lastVisibilityState = document.visibilityState;
            _lastFullscreenState = !!document.fullscreenElement;

            // Status indicator — insert before timer widget
            const topbarRight = document.querySelector('.test-topbar-right');
            if (topbarRight) {
                _statusEl = document.createElement('div');
                _statusEl.id        = 'proc-status-indicator';
                _statusEl.className = 'proctoring-status';
                topbarRight.insertAdjacentElement('beforebegin', _statusEl);
            }

            _updateStatus('STARTING');

            try {
                document.addEventListener('visibilitychange', _handleVisibilityChange);
                document.addEventListener('fullscreenchange',  _handleFullscreenChange);

                _isActive = true;

                // Enable Stage 6.5 Browser Restriction Layer
                _enableRestrictions();

                const isVisible    = (document.visibilityState === 'visible');
                const isFullscreen = !!document.fullscreenElement;

                if (isVisible && isFullscreen) {
                    _enforcementState = STATE.FOCUSED;
                } else if (!isVisible && isFullscreen) {
                    _enforcementState = STATE.FOCUS_LOST;
                } else if (isVisible && !isFullscreen) {
                    _enforcementState = STATE.FULLSCREEN_LOST;
                } else {
                    _enforcementState = STATE.FOCUS_AND_FULLSCREEN_LOST;
                }

                const ctx = _safeContext();
                _logEvent('PROCTORING_STARTED', {
                    source:      'init',
                    description: 'Browser monitoring initialized after readiness check',
                    browser: {
                        user_agent: ctx.user_agent,
                        platform:   ctx.platform,
                        language:   ctx.language
                    },
                    screen:   { w: ctx.screen_w, h: ctx.screen_h },
                    viewport: { w: ctx.viewport_w, h: ctx.viewport_h },
                    fullscreen:       ctx.fullscreen,
                    visibility_state: ctx.visibility,
                    enforcement_state:_enforcementState,
                    restriction_state:_restrictionState,
                    client_ts_ms:     ctx.client_ts_ms
                });

                if (_enforcementState === STATE.FOCUSED) {
                    _updateStatus('ACTIVE');
                } else {
                    _updateStatus('WARNING');
                    _showEnforcementOverlay(_enforcementState);
                }

            } catch (err) {
                console.error('ProctoringEngine init failed:', err);
                _enforcementState = STATE.ERROR;
                _logEvent('PROCTORING_ERROR', {
                    source:      'init',
                    description: 'Proctoring initialization encountered an error',
                    error_code:  'INIT_FAILURE'
                });
                _updateStatus('ERROR');
            }
        },

        /**
         * getState()
         * Returns current enforcement state.
         */
        getState: function () {
            return _enforcementState;
        },

        /**
         * getRestrictionState()
         * Returns current browser restriction state.
         */
        getRestrictionState: function () {
            return _restrictionState;
        },

        /**
         * logMediaEvent(eventType, detailObj)
         * Stage 6.6.3: Safely logs media lifecycle events with diagnostic-only metadata
         */
        logMediaEvent: function (eventType, detailObj = {}) {
            if (!MEDIA_EVENT_TYPES.has(eventType)) {
                console.warn('ProctoringEngine: unknown media event type', eventType);
                return;
            }
            // Strip any sensitive media tracks, stream objects, or binary data
            const sanitized = Object.assign({}, detailObj);
            delete sanitized.stream;
            delete sanitized.track;
            delete sanitized.tracks;
            delete sanitized.blob;
            delete sanitized.image;
            delete sanitized.screenshot;
            delete sanitized.video;

            _logEvent(eventType, sanitized);
        },

        /**
         * stop()
         * Idempotent — safe to call multiple times.
         */
        stop: function () {
            // Release Stage 6.6.1 Camera resources
            CameraManager.cleanup();

            // Release Stage 6.6.4 Screen Share resources
            ScreenShareManager.cleanup();

            if (!_isActive) return;
            _isActive = false;

            document.removeEventListener('visibilitychange', _handleVisibilityChange);
            document.removeEventListener('fullscreenchange',  _handleFullscreenChange);

            // Disable Stage 6.5 Browser Restriction Layer
            _disableRestrictions();

            _enforcementState = STATE.STOPPED;

            _logEvent('PROCTORING_STOPPED', {
                source:      'stop',
                description: 'Assessment submitted — proctoring session ended'
            });

            _updateStatus('STOPPED');
            _hideWarnBanner();
            _hideEnforcementOverlay();
        }
    };

})();

// Ensure camera, screen sharing, and monitoring are completely cleaned up on page unload
if (typeof window !== 'undefined') {
    window.addEventListener('beforeunload', function () {
        CameraManager.cleanup();
        ScreenShareManager.cleanup();
    });
}


