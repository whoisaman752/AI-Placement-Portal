<?php
/**
 * backend/assessment/get_result.php
 * Phase 5 — Stage 5.4
 *
 * Returns the completed result for a test session.
 * Requires authentication and session ownership.
 * Accepts both 'completed' and 'expired' sessions.
 * Never returns answer keys or correct_option values.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function json_out(bool $ok, array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode(
        $ok ? array_merge(['success' => true], $payload)
            : array_merge(['success' => false], $payload),
        JSON_UNESCAPED_UNICODE
    );
    exit();
}

// ── Auth ──────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    json_out(false, ['message' => 'Authentication required.'], 401);
}

$user_id    = (int)$_SESSION['user_id'];
$session_id = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;

if ($session_id <= 0) {
    json_out(false, ['message' => 'Invalid session ID.'], 400);
}

// ── DB ────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/../../backend/config.php';

$stmt = $conn->prepare(
    "SELECT ts.id, ts.status, ts.score, ts.correct_count, ts.total_questions,
            ts.time_taken_seconds, ts.submitted_at, ts.started_at,
            t.title, t.pass_mark, t.duration_minutes,
            tc.name AS category
     FROM   test_sessions ts
     INNER JOIN tests t           ON t.id  = ts.test_id
     INNER JOIN test_categories tc ON tc.id = t.category_id
     WHERE  ts.id = ? AND ts.user_id = ?"
);
$stmt->bind_param('ii', $session_id, $user_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    json_out(false, ['message' => 'Test result not found.'], 404);
}

if ($session['status'] === 'in_progress') {
    json_out(false, ['message' => 'Test is still in progress.'], 403);
}

// ── Answer stats ──────────────────────────────────────────────────────────
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS answered_count
     FROM   test_answers
     WHERE  session_id = ?"
);
$stmt->bind_param('i', $session_id);
$stmt->execute();
$ans_stats = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

$total      = (int)$session['total_questions'];
$correct    = (int)$session['correct_count'];
$answered   = (int)$ans_stats['answered_count'];
$incorrect  = max(0, $answered - $correct);
$unanswered = max(0, $total - $answered);
$score      = (float)$session['score'];
$pass_mark  = (float)$session['pass_mark'];
$passed     = ($score >= $pass_mark);

$time_s   = (int)$session['time_taken_seconds'];
$time_fmt = sprintf('%02d:%02d', intdiv($time_s, 60), $time_s % 60);

json_out(true, [
    'result' => [
        'test_title'         => $session['title'],
        'category'           => $session['category'],
        'score'              => $score,
        'correct_count'      => $correct,
        'total_questions'    => $total,
        'answered_count'     => $answered,
        'incorrect_count'    => $incorrect,
        'unanswered_count'   => $unanswered,
        'time_taken_seconds' => $time_s,
        'time_taken_fmt'     => $time_fmt,
        'pass_mark'          => $pass_mark,
        'passed'             => $passed,
        'status'             => $session['status'],
        'submitted_at'       => $session['submitted_at'],
    ],
]);
