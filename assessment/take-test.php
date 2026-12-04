<?php
/**
 * assessment/take-test.php
 * Phase 5 — Stage 5.4
 *
 * Student test-taking page.
 * Self-contained HTML (not using includes/header.php) because:
 *   - Asset paths (css/style.css, js/) are relative to the root,
 *     which would break when served from the assessment/ subdirectory.
 *   - Assessment environment intentionally uses a minimal UI (no full navbar).
 */

// ── Bootstrap session & auth ──────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// ── Validate test_id ──────────────────────────────────────────────────────
$test_id = isset($_GET['test_id']) ? (int)$_GET['test_id'] : 0;
if ($test_id <= 0) {
    header('Location: ../mock-tests.php');
    exit();
}

require_once __DIR__ . '/../backend/config.php';

// ── Fetch test details ─────────────────────────────────────────────────────
$stmt = $conn->prepare(
    "SELECT t.id, t.title, t.description, t.duration_minutes,
            t.total_questions, t.pass_mark, t.is_active,
            tc.name AS category
     FROM   tests t
     INNER JOIN test_categories tc ON tc.id = t.category_id
     WHERE  t.id = ? AND t.is_active = 1"
);
$stmt->bind_param('i', $test_id);
$stmt->execute();
$test = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$test) {
    // Test not found or not active
    header('Location: ../mock-tests.php');
    exit();
}

// ── Check for existing in_progress session ────────────────────────────────
$stmt = $conn->prepare(
    "SELECT id, started_at
     FROM   test_sessions
     WHERE  user_id = ? AND test_id = ? AND status = 'in_progress'
     ORDER BY started_at DESC
     LIMIT 1"
);
$stmt->bind_param('ii', $user_id, $test_id);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();
$stmt->close();

$duration_sec = (int)$test['duration_minutes'] * 60;

if ($existing) {
    $session_id    = (int)$existing['id'];
    $started_at_ts = strtotime($existing['started_at']);
    $elapsed       = time() - $started_at_ts;

    if ($elapsed >= $duration_sec) {
        // Time expired — auto-submit the session now (server-side scoring)
        _auto_expire_session($conn, $session_id, (int)$test['id'], $duration_sec);
        $conn->close();
        header('Location: test-results.php?session_id=' . $session_id . '&auto=1');
        exit();
    }
    // Resume valid in-progress session
} else {
    // Create new session
    $ip   = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare(
        "INSERT INTO test_sessions (user_id, test_id, status, total_questions, ip_address)
         VALUES (?, ?, 'in_progress', ?, ?)"
    );
    $stmt->bind_param('iiis', $user_id, $test_id, $test['total_questions'], $ip);
    $stmt->execute();
    $session_id = (int)$conn->insert_id;
    $stmt->close();

    // Retrieve the DB-stamped started_at for this new session
    $stmt = $conn->prepare("SELECT UNIX_TIMESTAMP(started_at) AS ts FROM test_sessions WHERE id = ?");
    $stmt->bind_param('i', $session_id);
    $stmt->execute();
    $started_at_ts = (int)$stmt->get_result()->fetch_assoc()['ts'];
    $stmt->close();
}

$conn->close();

// ── Shared scoring helper used when time expires on page-load ─────────────
function _auto_expire_session(mysqli $conn, int $session_id, int $test_id, int $duration_sec): void {
    // Get all questions
    $stmt = $conn->prepare("SELECT id, correct_option FROM questions WHERE test_id = ? ORDER BY id ASC");
    $stmt->bind_param('i', $test_id);
    $stmt->execute();
    $q_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Get saved answers
    $stmt = $conn->prepare("SELECT question_id, selected_option FROM test_answers WHERE session_id = ?");
    $stmt->bind_param('i', $session_id);
    $stmt->execute();
    $a_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $saved = [];
    foreach ($a_rows as $a) {
        $saved[(int)$a['question_id']] = $a['selected_option'];
    }

    $total   = count($q_rows);
    $correct = 0;
    foreach ($q_rows as $q) {
        if (isset($saved[(int)$q['id']]) && $saved[(int)$q['id']] === $q['correct_option']) {
            $correct++;
        }
    }
    $score    = $total > 0 ? round(($correct / $total) * 100, 2) : 0.00;
    $time_sec = $duration_sec;   // full duration consumed

    $stmt = $conn->prepare(
        "UPDATE test_sessions
         SET status = 'expired', submitted_at = NOW(), score = ?,
             correct_count = ?, total_questions = ?, time_taken_seconds = ?
         WHERE id = ? AND status = 'in_progress'"
    );
    $stmt->bind_param('diiii', $score, $correct, $total, $time_sec, $session_id);
    $stmt->execute();
    $stmt->close();
}

// ── Embed safe JS values ──────────────────────────────────────────────────
$js_session_id    = $session_id;
$js_started_ts    = $started_at_ts;
$js_duration_sec  = $duration_sec;
$js_test_title    = json_encode($test['title']);          // JSON-safe
$js_test_category = json_encode($test['category']);
$js_total_q       = (int)$test['total_questions'];
$page_title       = htmlspecialchars($test['title'], ENT_QUOTES, 'UTF-8') . ' — CollegeConnect';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    <!-- Prevent search-engine indexing of the live test page -->
    <meta name="robots" content="noindex, nofollow">

    <!-- Google Fonts (same as global) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- CollegeConnect design tokens (read-only) -->
    <link rel="stylesheet" href="../css/style.css?v=5">

    <!-- Assessment-specific styles -->
    <link rel="stylesheet" href="assessment.css">
</head>
<body class="take-test-body">

<!-- ═══════════════════════════════════════════════════════════════════
     TEST TOPBAR — Brand | Test title | Live timer
══════════════════════════════════════════════════════════════════════ -->
<header class="test-topbar" id="test-topbar">
    <a class="test-topbar-brand" id="test-topbar-brand" href="../mock-tests.php" title="Back to Mock Tests">
        🎓 <span>CollegeConnect</span>
    </a>

    <div class="test-topbar-center">
        <span class="test-topbar-category" id="topbar-category"><!-- set by JS --></span>
        <span class="test-topbar-title"    id="topbar-title">Loading…</span>
    </div>

    <div class="test-topbar-right">
        <div class="screen-share-indicator" id="screen-share-indicator" style="display:none;" title="Screen sharing is active">
            <span class="rc-live-dot rc-live-dot-screen"></span>
            <span class="screen-share-indicator-text">Screen Shared</span>
        </div>
        <div class="timer-widget" id="timer-widget">
            <svg class="timer-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
            <span class="timer-value" id="timer-value">--:--</span>
        </div>
    </div>
</header>

<!-- ═══════════════════════════════════════════════════════════════════
     PROCTORING READINESS OVERLAY  (Stage 6.3)
     Shown before questions load. Hidden once candidate passes readiness.
══════════════════════════════════════════════════════════════════════ -->
<div id="rc-overlay" class="rc-overlay" role="dialog" aria-modal="true"
     aria-labelledby="rc-heading">
    <div class="rc-card">

        <!-- Header -->
        <div class="rc-header">
            <span class="rc-shield-icon" aria-hidden="true">🛡️</span>
            <h2 class="rc-heading" id="rc-heading">Proctoring Readiness Check</h2>
            <p class="rc-subheading">
                Before your assessment begins, we need to verify your browser environment.
            </p>
        </div>

        <!-- Checks table -->
        <div class="rc-checks" role="table" aria-label="Readiness checks">

            <!-- Check A: JavaScript -->
            <div class="rc-row" id="rc-row-js" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">⚙️</span>
                    Proctoring Engine
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-js"
                          aria-label="Checking">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-js" aria-live="polite"></div>

            <!-- Check B: Visibility -->
            <div class="rc-row" id="rc-row-visibility" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">👁️</span>
                    Page Visibility
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-visibility"
                          aria-label="Checking">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-visibility" aria-live="polite"></div>

            <!-- Check C: Fullscreen API -->
            <div class="rc-row" id="rc-row-fs_api" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">🖥️</span>
                    Fullscreen Support
                    <span class="rc-required-tag">Required</span>
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-fs_api"
                          aria-label="Checking">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-fs_api" aria-live="polite"></div>

            <!-- Check D: Fullscreen Entry -->
            <div class="rc-row" id="rc-row-fs_entry" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">⛶</span>
                    Fullscreen Active
                    <span class="rc-required-tag">Required</span>
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-fs_entry"
                          aria-label="Waiting for user action">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-fs_entry" aria-live="polite"></div>

            <!-- Check E: Secure Context (Stage 6.6.2: promoted to Required) -->
            <div class="rc-row" id="rc-row-secure" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">🔒</span>
                    Secure Context
                    <span class="rc-required-tag">Required</span>
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-secure"
                          aria-label="Checking">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-secure" aria-live="polite"></div>

            <!-- Check F: Browser Capability -->
            <div class="rc-row" id="rc-row-browser" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">🌐</span>
                    Browser Compatibility
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-checking" id="rc-badge-browser"
                          aria-label="Checking">◌ Checking…</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-browser" aria-live="polite"></div>

            <!-- Check G: Webcam Verification (Stage 6.6.1) -->
            <div class="rc-row" id="rc-row-webcam" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">📷</span>
                    Webcam Verification
                    <span class="rc-optional-tag">Optional</span>
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-skipped" id="rc-badge-webcam"
                          aria-label="Not Enabled">○ Not Enabled</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-webcam" aria-live="polite"></div>

            <!-- Check H: Screen Sharing (Stage 6.6.4) -->
            <div class="rc-row" id="rc-row-screen" role="row">
                <div class="rc-row-label" role="cell">
                    <span class="rc-row-icon" aria-hidden="true">🖥️</span>
                    Screen Sharing
                    <span class="rc-optional-tag">Optional</span>
                </div>
                <div class="rc-row-status" role="cell">
                    <span class="rc-badge rc-skipped" id="rc-badge-screen"
                          aria-label="Not Enabled">○ Not Enabled</span>
                </div>
            </div>
            <div class="rc-detail" id="rc-detail-screen" aria-live="polite"></div>

        </div><!-- /rc-checks -->

        <!-- Webcam Consent & Live Preview (Stage 6.6.1) -->
        <div class="rc-camera-action" id="rc-camera-action">
            <div class="rc-camera-header">
                <p class="rc-camera-instruction" id="rc-camera-instruction">
                    Webcam verification helps verify test integrity. Camera feed is monitored locally on your device only; no audio or screenshots are recorded.
                </p>
                <div class="rc-camera-controls">
                    <button class="rc-btn-camera rc-btn-camera-enable" id="rc-btn-camera-enable" type="button">
                        <span aria-hidden="true">📷</span> Enable Camera
                    </button>
                    <button class="rc-btn-camera rc-btn-camera-retry" id="rc-btn-camera-retry" type="button" style="display:none;">
                        <span aria-hidden="true">🔄</span> Retry Camera
                    </button>
                    <button class="rc-btn-camera rc-btn-camera-stop" id="rc-btn-camera-stop" type="button" style="display:none;">
                        <span aria-hidden="true">⏹</span> Stop Camera
                    </button>
                </div>
            </div>
            <!-- Live Preview Container -->
            <div class="rc-camera-preview-wrap" id="rc-camera-preview-wrap" style="display:none;">
                <video id="rc-camera-video" class="rc-camera-video" autoplay muted playsinline></video>
                <div class="rc-camera-live-badge">
                    <span class="rc-live-dot"></span> LIVE CAMERA
                </div>
            </div>
        </div>

        <!-- Screen Sharing Consent & Status (Stage 6.6.4) -->
        <div class="rc-screen-action" id="rc-screen-action">
            <div class="rc-screen-header">
                <p class="rc-screen-instruction" id="rc-screen-instruction">
                    Screen sharing helps verify your workspace. Choose "Entire Screen" when prompted. No screenshots or recordings are uploaded.
                </p>
                <div class="rc-screen-controls">
                    <button class="rc-btn-screen rc-btn-screen-enable" id="rc-btn-screen-enable" type="button">
                        <span aria-hidden="true">🖥️</span> Share Screen
                    </button>
                    <button class="rc-btn-screen rc-btn-screen-retry" id="rc-btn-screen-retry" type="button" style="display:none;">
                        <span aria-hidden="true">🔄</span> Retry Screen Share
                    </button>
                    <button class="rc-btn-screen rc-btn-screen-stop" id="rc-btn-screen-stop" type="button" style="display:none;">
                        <span aria-hidden="true">⏹</span> Stop Sharing
                    </button>
                </div>
            </div>
            <!-- Active Status Display -->
            <div class="rc-screen-status-wrap" id="rc-screen-status-wrap" style="display:none;">
                <div class="rc-screen-live-badge">
                    <span class="rc-live-dot rc-live-dot-screen"></span> SCREEN SHARING ACTIVE
                </div>
                <span class="rc-screen-surface-label" id="rc-screen-surface-label">Entire Screen</span>
            </div>
        </div>

        <!-- Fullscreen action -->
        <div class="rc-fs-action" id="rc-fs-action">
            <p class="rc-fs-instruction">
                Fullscreen mode is required for a proctored assessment.
                Click the button below to enable it.
            </p>
            <button class="rc-btn-fs" id="rc-btn-fullscreen" type="button">
                <span aria-hidden="true">⛶</span> Enable Fullscreen
            </button>
        </div>

        <!-- Overall status -->
        <div class="rc-overall rc-overall-checking" id="rc-overall-status"
             aria-live="polite" role="status">
            Verifying your browser…
        </div>

        <!-- Actions -->
        <div class="rc-actions">
            <a href="../mock-tests.php" class="rc-btn-cancel" id="rc-btn-cancel">← Back to Tests</a>
            <button class="rc-btn-start" id="rc-btn-start" type="button" disabled
                    aria-disabled="true">
                Begin Assessment
            </button>
        </div>

    </div><!-- /rc-card -->
</div><!-- /rc-overlay -->

<!-- ═══════════════════════════════════════════════════════════════════
     LOADING OVERLAY  (hidden during readiness; shown while questions load)
══════════════════════════════════════════════════════════════════════ -->
<div id="test-loading-overlay" style="display:none">
    <div class="loading-spinner-wrap">
        <div class="loading-spinner"></div>
        <p class="loading-text">Loading your test…</p>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     MAIN TEST LAYOUT  (shown after questions load)
══════════════════════════════════════════════════════════════════════ -->
<div class="take-test-layout" id="take-test-layout" style="display:none">

    <!-- ── Sidebar ──────────────────────────────────────────── -->
    <aside class="test-sidebar">

        <div class="sidebar-block">
            <p class="sidebar-heading">Questions</p>
            <div class="q-nav-grid" id="q-nav-grid">
                <!-- Rendered by JS -->
            </div>
        </div>

        <div class="sidebar-block sidebar-legend">
            <div class="legend-item">
                <span class="legend-dot dot-current"></span>  Current
            </div>
            <div class="legend-item">
                <span class="legend-dot dot-answered"></span> Answered
            </div>
            <div class="legend-item">
                <span class="legend-dot dot-skipped"></span>  Not answered
            </div>
        </div>

        <div class="sidebar-block sidebar-stats">
            <div class="stat-row">
                <span class="stat-label-txt">Answered</span>
                <span class="stat-val" id="stat-answered">0</span>
            </div>
            <div class="stat-row">
                <span class="stat-label-txt">Unanswered</span>
                <span class="stat-val" id="stat-unanswered"><?= $js_total_q ?></span>
            </div>
        </div>

        <button class="btn-final-submit" id="btn-submit-test">
            Submit Test
        </button>

    </aside>

    <!-- ── Main question area ────────────────────────────────── -->
    <main class="test-main">
        <div class="question-card" id="question-card">

            <!-- Progress line -->
            <div class="q-card-progress">
                <span class="q-progress-label">
                    Question <span id="q-num-current">1</span> of <span id="q-num-total">?</span>
                </span>
                <div class="q-progress-bar-wrap">
                    <div class="q-progress-bar" id="q-progress-bar"></div>
                </div>
            </div>

            <!-- Question text -->
            <div class="q-text" id="q-text">…</div>

            <!-- Options -->
            <div class="q-options-list" id="q-options-list">
                <!-- Rendered by JS -->
            </div>

            <!-- Previous / Next navigation -->
            <div class="q-nav-btns">
                <button class="btn-q-nav btn-q-prev" id="btn-prev" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="15 18 9 12 15 6"/>
                    </svg>
                    Previous
                </button>
                <button class="btn-q-nav btn-q-next" id="btn-next">
                    Next
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="9 18 15 12 9 6"/>
                    </svg>
                </button>
            </div>

        </div><!-- /question-card -->
    </main>

</div><!-- /take-test-layout -->

<!-- ═══════════════════════════════════════════════════════════════════
     ERROR STATE (shown if API fails)
══════════════════════════════════════════════════════════════════════ -->
<div id="test-error-state" style="display:none">
    <div class="error-state-wrap">
        <span class="error-icon">⚠️</span>
        <h3>Could not load the test</h3>
        <p id="error-msg">An unexpected error occurred.</p>
        <a href="../mock-tests.php" class="btn-back-lobby">Back to Mock Tests</a>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     TIME'S UP OVERLAY
══════════════════════════════════════════════════════════════════════ -->
<div class="full-overlay" id="timesup-overlay" style="display:none">
    <div class="overlay-card">
        <div class="overlay-icon">⏰</div>
        <h2>Time's Up!</h2>
        <p>Your test is being submitted automatically…</p>
        <div class="submitting-spinner"></div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     SUBMIT CONFIRMATION MODAL
══════════════════════════════════════════════════════════════════════ -->
<div class="full-overlay" id="confirm-overlay" style="display:none">
    <div class="overlay-card confirm-card">
        <div class="overlay-icon">📋</div>
        <h2>Submit Test?</h2>
        <p id="confirm-summary">You have answered 0 of 0 questions.</p>
        <p class="confirm-warning" id="confirm-warning" style="display:none">
            ⚠️ You have unanswered questions. They will be marked as skipped.
        </p>
        <div class="confirm-actions">
            <button class="btn-confirm-cancel" id="btn-confirm-cancel">Keep Answering</button>
            <button class="btn-confirm-submit" id="btn-confirm-submit">Yes, Submit</button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     SUBMITTING OVERLAY
══════════════════════════════════════════════════════════════════════ -->
<div class="full-overlay" id="submitting-overlay" style="display:none">
    <div class="overlay-card">
        <div class="submitting-spinner"></div>
        <p style="margin-top:1.25rem; color:#fff; font-size:1.05rem;">
            Evaluating your answers…
        </p>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     BOOTSTRAP JS
══════════════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- ═══════════════════════════════════════════════════════════════════
     EMBEDDED SERVER VARIABLES  (integers / JSON — no XSS risk)
══════════════════════════════════════════════════════════════════════ -->
<script>
const SESSION_ID      = <?= $js_session_id ?>;
const STARTED_AT_TS   = <?= $js_started_ts ?>;
const DURATION_SEC    = <?= $js_duration_sec ?>;
const TEST_TITLE      = <?= $js_test_title ?>;
const TEST_CATEGORY   = <?= $js_test_category ?>;
const API_BASE        = '../backend/assessment/';
const RESULTS_URL     = 'test-results.php';
</script>

<script src="proctoring.js"></script>

<!-- ═══════════════════════════════════════════════════════════════════
     ASSESSMENT ENGINE
══════════════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    // ── State ─────────────────────────────────────────────────────────────
    let questions      = [];
    let savedAnswers   = {};    // { question_id (number): 'a'|'b'|'c'|'d' }
    let currentIndex   = 0;
    let timerInterval  = null;
    let submitCalled   = false;

    // ── DOM refs ──────────────────────────────────────────────────────────
    const loadingOverlay   = document.getElementById('test-loading-overlay');
    const testLayout       = document.getElementById('take-test-layout');
    const errorState       = document.getElementById('test-error-state');
    const errorMsg         = document.getElementById('error-msg');
    const timesupOverlay   = document.getElementById('timesup-overlay');
    const confirmOverlay   = document.getElementById('confirm-overlay');
    const confirmSummary   = document.getElementById('confirm-summary');
    const confirmWarning   = document.getElementById('confirm-warning');
    const submittingOverlay= document.getElementById('submitting-overlay');
    const timerEl          = document.getElementById('timer-value');
    const timerWidget      = document.getElementById('timer-widget');
    const qNavGrid         = document.getElementById('q-nav-grid');
    const qText            = document.getElementById('q-text');
    const qOptionsList     = document.getElementById('q-options-list');
    const qNumCurrent      = document.getElementById('q-num-current');
    const qNumTotal        = document.getElementById('q-num-total');
    const qProgressBar     = document.getElementById('q-progress-bar');
    const statAnswered     = document.getElementById('stat-answered');
    const statUnanswered   = document.getElementById('stat-unanswered');
    const btnPrev          = document.getElementById('btn-prev');
    const btnNext          = document.getElementById('btn-next');
    const btnSubmit        = document.getElementById('btn-submit-test');
    const topbarTitle      = document.getElementById('topbar-title');
    const topbarCategory   = document.getElementById('topbar-category');

    // ── Initialise ────────────────────────────────────────────────────────
    topbarTitle.textContent    = TEST_TITLE;
    topbarCategory.textContent = TEST_CATEGORY;

    // ── Stage 6.3: Gate assessment start behind readiness check ──────────
    // ProctoringReadiness runs all checks. When the candidate passes and
    // clicks "Begin Assessment", the onSuccess callback fires once:
    //   1. Shows the loading overlay
    //   2. Loads questions
    //   3. Initialises ProctoringEngine (exactly once)
    ProctoringReadiness.init(SESSION_ID, API_BASE, function onReadinessComplete() {
        // Show loading overlay while questions fetch
        document.getElementById('test-loading-overlay').style.display = '';
        loadQuestions();
    });

    // ── Load questions from API ───────────────────────────────────────────
    function loadQuestions() {
        fetch(API_BASE + 'get_questions.php?session_id=' + SESSION_ID)
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    showError(data.message || 'Failed to load questions.');
                    return;
                }

                questions = data.questions;

                // Restore saved answers (object keyed by question_id as string)
                if (data.saved_answers) {
                    for (const [qid, opt] of Object.entries(data.saved_answers)) {
                        savedAnswers[parseInt(qid, 10)] = opt;
                    }
                }

                qNumTotal.textContent = questions.length;

                // Hide loading, show layout
                loadingOverlay.style.display = 'none';
                testLayout.style.display     = '';

                buildNavGrid();
                renderQuestion(0);
                startTimer();

                // Stage 6.3: ProctoringEngine is initialised here — after readiness
                // completed and questions loaded. This is the single init point.
                ProctoringEngine.init(SESSION_ID, API_BASE);
            })
            .catch(err => {
                console.error('loadQuestions error:', err);
                showError('Network error while loading the test. Please refresh.');
            });
    }

    // ── Build sidebar question-number grid ────────────────────────────────
    function buildNavGrid() {
        qNavGrid.innerHTML = '';
        questions.forEach((q, idx) => {
            const btn = document.createElement('button');
            btn.className   = 'q-nav-btn';
            btn.textContent = q.num;
            btn.dataset.idx = idx;
            btn.addEventListener('click', () => renderQuestion(idx));
            qNavGrid.appendChild(btn);
        });
    }

    // ── Render a single question ──────────────────────────────────────────
    function renderQuestion(index) {
        if (index < 0 || index >= questions.length) return;
        currentIndex = index;

        const q = questions[index];

        // Header counters
        qNumCurrent.textContent = q.num;

        // Progress bar
        const pct = ((index + 1) / questions.length) * 100;
        qProgressBar.style.width = pct + '%';

        // Question text
        qText.textContent = q.question_text;

        // Options
        qOptionsList.innerHTML = '';
        ['a', 'b', 'c', 'd'].forEach(opt => {
            const label = document.createElement('label');
            label.className = 'option-label';
            if (savedAnswers[q.id] === opt) {
                label.classList.add('selected');
            }

            const radio = document.createElement('input');
            radio.type    = 'radio';
            radio.name    = 'q_option_' + q.id;
            radio.value   = opt;
            radio.checked = (savedAnswers[q.id] === opt);
            radio.addEventListener('change', () => handleAnswer(q.id, opt));

            const optBadge = document.createElement('span');
            optBadge.className   = 'opt-badge';
            optBadge.textContent = opt.toUpperCase();

            const optText = document.createElement('span');
            optText.className   = 'opt-text';
            optText.textContent = q['option_' + opt];

            label.appendChild(radio);
            label.appendChild(optBadge);
            label.appendChild(optText);
            qOptionsList.appendChild(label);
        });

        // Prev / Next buttons
        btnPrev.disabled = (index === 0);
        btnNext.disabled = (index === questions.length - 1);

        // Nav grid highlight
        updateNavGrid();
        updateStats();
    }

    // ── Handle answer selection ───────────────────────────────────────────
    function handleAnswer(questionId, option) {
        // Update local state
        savedAnswers[questionId] = option;

        // Update option label styles
        document.querySelectorAll('#q-options-list .option-label').forEach(lbl => {
            lbl.classList.remove('selected');
            if (lbl.querySelector('input').value === option) {
                lbl.classList.add('selected');
            }
        });

        updateNavGrid();
        updateStats();

        // Persist to server (fire-and-forget; silent fail is acceptable —
        // the server will always be able to score from whatever was saved)
        const fd = new FormData();
        fd.append('session_id',     SESSION_ID);
        fd.append('question_id',    questionId);
        fd.append('selected_option', option);

        fetch(API_BASE + 'save_answer.php', { method: 'POST', body: fd })
            .catch(err => console.warn('save_answer network error:', err));
    }

    // ── Update sidebar nav grid visual states ─────────────────────────────
    function updateNavGrid() {
        const btns = qNavGrid.querySelectorAll('.q-nav-btn');
        btns.forEach((btn, idx) => {
            const q = questions[idx];
            btn.classList.remove('nav-current', 'nav-answered', 'nav-skipped');
            if (idx === currentIndex) {
                btn.classList.add('nav-current');
            } else if (savedAnswers[q.id]) {
                btn.classList.add('nav-answered');
            } else {
                btn.classList.add('nav-skipped');
            }
        });
    }

    // ── Update answered / unanswered counters ─────────────────────────────
    function updateStats() {
        const answeredCount   = Object.keys(savedAnswers).length;
        const unansweredCount = questions.length - answeredCount;
        statAnswered.textContent   = answeredCount;
        statUnanswered.textContent = unansweredCount;
    }

    // ── Countdown timer ───────────────────────────────────────────────────
    function startTimer() {
        const endTime = STARTED_AT_TS + DURATION_SEC;

        function tick() {
            const now       = Math.floor(Date.now() / 1000);
            const remaining = endTime - now;

            if (remaining <= 0) {
                clearInterval(timerInterval);
                timerEl.textContent = '00:00';
                triggerAutoSubmit();
                return;
            }

            const mins = Math.floor(remaining / 60);
            const secs = remaining % 60;
            timerEl.textContent =
                String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');

            // Visual warning when ≤ 60 s remain
            if (remaining <= 60) {
                timerWidget.classList.add('timer-critical');
            } else if (remaining <= 120) {
                timerWidget.classList.add('timer-warning');
                timerWidget.classList.remove('timer-critical');
            }
        }

        tick(); // immediate first render
        timerInterval = setInterval(tick, 1000);
    }

    // ── Auto-submit when timer hits zero ──────────────────────────────────
    function triggerAutoSubmit() {
        if (submitCalled) return;
        timesupOverlay.style.display = 'flex';
        // Give the "Time's Up" overlay 1.8 s to display, then submit
        setTimeout(() => doSubmit(true), 1800);
    }

    // ── Manual submit button ──────────────────────────────────────────────
    btnSubmit.addEventListener('click', showConfirmModal);

    document.getElementById('btn-confirm-cancel').addEventListener('click', () => {
        confirmOverlay.style.display = 'none';
    });

    document.getElementById('btn-confirm-submit').addEventListener('click', () => {
        confirmOverlay.style.display = 'none';
        doSubmit(false);
    });

    function showConfirmModal() {
        const answered   = Object.keys(savedAnswers).length;
        const total      = questions.length;
        const unanswered = total - answered;

        confirmSummary.textContent = `You have answered ${answered} of ${total} questions.`;

        if (unanswered > 0) {
            confirmWarning.textContent = `⚠️ ${unanswered} question(s) unanswered — they will be marked as skipped.`;
            confirmWarning.style.display = '';
        } else {
            confirmWarning.style.display = 'none';
        }

        confirmOverlay.style.display = 'flex';
    }

    // ── Core submit function ──────────────────────────────────────────────
    async function doSubmit(isAuto) {
        if (submitCalled) return;
        submitCalled = true;

        clearInterval(timerInterval);
        submittingOverlay.style.display = 'flex';

        const fd = new FormData();
        fd.append('session_id', SESSION_ID);
        if (isAuto) fd.append('auto', '1');

        // Stop Proctoring
        ProctoringEngine.stop();

        try {
            const res  = await fetch(API_BASE + 'submit_test.php', { method: 'POST', body: fd });
            const data = await res.json();

            if (data.success) {
                window.location.href = RESULTS_URL + '?session_id=' + SESSION_ID;
            } else {
                submittingOverlay.style.display = 'none';
                submitCalled = false;
                alert('Submission failed: ' + (data.message || 'Unknown error. Please try again.'));
            }
        } catch (err) {
            console.error('submit error:', err);
            submittingOverlay.style.display = 'none';
            submitCalled = false;
            alert('Network error during submission. Please check your connection and try again.');
        }
    }

    // ── Previous / Next buttons ───────────────────────────────────────────
    btnPrev.addEventListener('click', () => renderQuestion(currentIndex - 1));
    btnNext.addEventListener('click', () => renderQuestion(currentIndex + 1));

    // ── Error display ─────────────────────────────────────────────────────
    function showError(msg) {
        loadingOverlay.style.display = 'none';
        errorMsg.textContent         = msg;
        errorState.style.display     = 'flex';
    }

});
</script>

<!-- Floating Webcam PiP during active test (Stage 6.6.1) -->
<div id="proc-camera-pip" class="proc-camera-pip" style="display:none;">
    <video id="proc-camera-pip-video" autoplay muted playsinline></video>
    <div class="proc-camera-pip-badge">
        <span class="rc-live-dot"></span> CAMERA
    </div>
</div>

</body>
</html>
