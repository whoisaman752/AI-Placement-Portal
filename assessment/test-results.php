<?php
/**
 * assessment/test-results.php
 * Phase 5 — Stage 5.4
 *
 * Displays the completed test result for the logged-in student.
 * Server-side PHP rendering — no client-side API call required.
 * Self-contained HTML (same path reasons as take-test.php).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$user_id    = (int)$_SESSION['user_id'];
$session_id = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;

if ($session_id <= 0) {
    header('Location: ../mock-tests.php');
    exit();
}

require_once __DIR__ . '/../backend/config.php';

// ── Fetch session + test info, verify ownership ───────────────────────────
$stmt = $conn->prepare(
    "SELECT ts.id, ts.status, ts.score, ts.correct_count, ts.total_questions,
            ts.time_taken_seconds, ts.submitted_at, ts.started_at,
            t.title, t.pass_mark, t.duration_minutes, t.id AS test_id,
            tc.name AS category
     FROM   test_sessions ts
     INNER JOIN tests t            ON t.id  = ts.test_id
     INNER JOIN test_categories tc ON tc.id = t.category_id
     WHERE  ts.id = ? AND ts.user_id = ?"
);
$stmt->bind_param('ii', $session_id, $user_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Redirect if not found or not owned by this user
if (!$session) {
    $conn->close();
    header('Location: ../mock-tests.php');
    exit();
}

// If still in progress, maybe the time just expired — auto-submit and reload
if ($session['status'] === 'in_progress') {
    // Inline auto-expire
    $elapsed     = time() - strtotime($session['started_at']);
    $duration_sec = (int)$session['duration_minutes'] * 60;

    if ($elapsed >= $duration_sec) {
        // Time has elapsed — score and mark expired
        $q_stmt = $conn->prepare("SELECT id, correct_option FROM questions WHERE test_id = ? ORDER BY id ASC");
        $q_stmt->bind_param('i', $session['test_id']);
        $q_stmt->execute();
        $q_rows = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $q_stmt->close();

        $a_stmt = $conn->prepare("SELECT question_id, selected_option FROM test_answers WHERE session_id = ?");
        $a_stmt->bind_param('i', $session_id);
        $a_stmt->execute();
        $a_rows = $a_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $a_stmt->close();

        $saved = [];
        foreach ($a_rows as $a) { $saved[(int)$a['question_id']] = $a['selected_option']; }

        $total   = count($q_rows);
        $correct = 0;
        foreach ($q_rows as $q) {
            if (isset($saved[(int)$q['id']]) && $saved[(int)$q['id']] === $q['correct_option']) $correct++;
        }
        $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0.00;

        $upd = $conn->prepare(
            "UPDATE test_sessions SET status='expired', submitted_at=NOW(), score=?,
             correct_count=?, total_questions=?, time_taken_seconds=?
             WHERE id=? AND status='in_progress'"
        );
        $upd->bind_param('diiii', $score, $correct, $total, $duration_sec, $session_id);
        $upd->execute();
        $upd->close();
        $conn->close();

        // Reload this page to pick up the now-expired session
        header('Location: test-results.php?session_id=' . $session_id);
        exit();
    }

    // Still genuinely in progress — send back to the test
    $conn->close();
    header('Location: take-test.php?test_id=' . $session['test_id']);
    exit();
}

// ── Answer stats ──────────────────────────────────────────────────────────
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS answered_count FROM test_answers WHERE session_id = ?"
);
$stmt->bind_param('i', $session_id);
$stmt->execute();
$ans_stats    = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

// ── Compute display values ────────────────────────────────────────────────
$total      = (int)$session['total_questions'];
$correct    = (int)$session['correct_count'];
$answered   = (int)$ans_stats['answered_count'];
$incorrect  = max(0, $answered - $correct);
$unanswered = max(0, $total - $answered);
$score      = (float)$session['score'];
$pass_mark  = (float)$session['pass_mark'];
$passed     = ($score >= $pass_mark);

$time_s     = (int)$session['time_taken_seconds'];
$time_fmt   = sprintf('%02d:%02d', intdiv($time_s, 60), $time_s % 60);

$status_label = ($session['status'] === 'expired') ? 'Time Expired' : 'Submitted';

// ── Escape for HTML output ────────────────────────────────────────────────
$test_title  = htmlspecialchars($session['title'],    ENT_QUOTES, 'UTF-8');
$category    = htmlspecialchars($session['category'], ENT_QUOTES, 'UTF-8');
$page_title  = $test_title . ' — Result | CollegeConnect';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    <meta name="robots" content="noindex, nofollow">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- CollegeConnect design tokens -->
    <link rel="stylesheet" href="../css/style.css?v=5">

    <!-- Assessment-specific styles -->
    <link rel="stylesheet" href="assessment.css">
</head>
<body class="results-page-body">

<!-- ── Minimal top bar ────────────────────────────────────────────── -->
<header class="results-topbar">
    <a class="test-topbar-brand" href="../mock-tests.php">
        🎓 <span>CollegeConnect</span>
    </a>
    <span class="results-topbar-label">Test Result</span>
</header>

<!-- ── Result page ────────────────────────────────────────────────── -->
<main class="results-main">
    <div class="results-container">

        <!-- Status banner -->
        <div class="result-banner <?= $passed ? 'banner-pass' : 'banner-fail' ?>">
            <div class="result-banner-icon"><?= $passed ? '🏆' : '📝' ?></div>
            <div>
                <div class="result-verdict"><?= $passed ? 'PASSED' : 'NOT PASSED' ?></div>
                <div class="result-status-label"><?= $status_label ?></div>
            </div>
        </div>

        <!-- Test info -->
        <div class="result-test-info">
            <span class="result-cat-badge"><?= $category ?></span>
            <h1 class="result-test-title"><?= $test_title ?></h1>
        </div>

        <!-- Score ring + stats grid -->
        <div class="result-body">

            <!-- Score circle -->
            <div class="score-circle-wrap">
                <div class="score-circle <?= $passed ? 'circle-pass' : 'circle-fail' ?>">
                    <span class="score-pct"><?= number_format($score, 0) ?>%</span>
                    <span class="score-sub">Score</span>
                </div>
                <div class="pass-mark-note">Pass mark: <?= number_format($pass_mark, 0) ?>%</div>
            </div>

            <!-- Stats table -->
            <div class="result-stats-grid">
                <div class="result-stat-row">
                    <span class="rs-label">Correct Answers</span>
                    <span class="rs-value rs-correct"><?= $correct ?> / <?= $total ?></span>
                </div>
                <div class="result-stat-row">
                    <span class="rs-label">Incorrect Answers</span>
                    <span class="rs-value rs-incorrect"><?= $incorrect ?></span>
                </div>
                <div class="result-stat-row">
                    <span class="rs-label">Unanswered</span>
                    <span class="rs-value"><?= $unanswered ?></span>
                </div>
                <div class="result-stat-row">
                    <span class="rs-label">Questions Answered</span>
                    <span class="rs-value"><?= $answered ?> / <?= $total ?></span>
                </div>
                <div class="result-stat-row">
                    <span class="rs-label">Time Taken</span>
                    <span class="rs-value">⏱ <?= $time_fmt ?></span>
                </div>
                <div class="result-stat-row">
                    <span class="rs-label">Duration Allowed</span>
                    <span class="rs-value"><?= (int)$session['duration_minutes'] ?> minutes</span>
                </div>
            </div>

        </div><!-- /result-body -->

        <!-- Actions -->
        <div class="result-actions">
            <a href="../mock-tests.php" class="btn-result-back">← Back to Mock Tests</a>
            <a href="take-test.php?test_id=<?= (int)$session['test_id'] ?>" class="btn-result-retake">
                Retake This Test
            </a>
        </div>

    </div><!-- /results-container -->
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
