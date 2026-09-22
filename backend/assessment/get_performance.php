<?php
/**
 * backend/assessment/get_performance.php
 * Phase 5 — Stage 5.5
 *
 * Returns performance statistics and assessment attempt history
 * for the currently authenticated student.
 *
 * Security:
 *  - Requires valid PHP session.
 *  - user_id is ALWAYS taken from $_SESSION — never from GET/POST.
 *  - Uses prepared statements; no raw user input in SQL.
 *  - Only returns status IN ("completed", "expired") — never in_progress.
 *  - Never exposes correct_option or raw SQL errors.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// ── Helper ────────────────────────────────────────────────────────────────
function json_out(bool $ok, array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode(
        $ok ? array_merge(['success' => true], $payload)
            : array_merge(['success' => false], $payload),
        JSON_UNESCAPED_UNICODE
    );
    exit();
}

// ── Auth guard ────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    json_out(false, ['message' => 'Authentication required.'], 401);
}

// Always read user_id from session — never trust the client.
$user_id = (int)$_SESSION['user_id'];

// ── Database ──────────────────────────────────────────────────────────────
require_once __DIR__ . '/../../backend/config.php';

if ($conn->connect_error) {
    json_out(false, ['message' => 'Service temporarily unavailable. Please try again.'], 503);
}

// ── Statistics query ──────────────────────────────────────────────────────
$stat_stmt = $conn->prepare(
    "SELECT
        COUNT(*)                                                    AS total_attempts,
        ROUND(AVG(ts.score), 1)                                     AS average_score,
        SUM(CASE WHEN ts.score >= t.pass_mark THEN 1 ELSE 0 END)   AS passed_count
     FROM test_sessions ts
     INNER JOIN tests t ON t.id = ts.test_id
     WHERE ts.user_id = ?
       AND ts.status IN ('completed', 'expired')"
);

if (!$stat_stmt) {
    json_out(false, ['message' => 'Service temporarily unavailable. Please try again.'], 503);
}

$stat_stmt->bind_param('i', $user_id);
$stat_stmt->execute();
$stats_row = $stat_stmt->get_result()->fetch_assoc();
$stat_stmt->close();

$total_attempts = (int)($stats_row['total_attempts'] ?? 0);
$average_score  = ($total_attempts > 0 && $stats_row['average_score'] !== null)
                    ? (float)$stats_row['average_score']
                    : null;
$passed_count   = (int)($stats_row['passed_count'] ?? 0);

// ── Attempts history query ────────────────────────────────────────────────
$att_stmt = $conn->prepare(
    "SELECT
        ts.id                AS session_id,
        ts.test_id,
        t.title              AS test_title,
        tc.name              AS category,
        ts.score,
        ts.correct_count,
        ts.total_questions,
        ts.time_taken_seconds,
        t.pass_mark,
        ts.status,
        ts.submitted_at
     FROM test_sessions ts
     INNER JOIN tests t            ON t.id  = ts.test_id
     INNER JOIN test_categories tc ON tc.id = t.category_id
     WHERE ts.user_id = ?
       AND ts.status IN ('completed', 'expired')
     ORDER BY ts.submitted_at DESC
     LIMIT 20"
);

if (!$att_stmt) {
    json_out(false, ['message' => 'Service temporarily unavailable. Please try again.'], 503);
}

$att_stmt->bind_param('i', $user_id);
$att_stmt->execute();
$att_result = $att_stmt->get_result();

$attempts = [];
while ($row = $att_result->fetch_assoc()) {
    $score     = (float)$row['score'];
    $pass_mark = (float)$row['pass_mark'];
    $passed    = ($score >= $pass_mark);

    $time_s   = (int)$row['time_taken_seconds'];
    $time_fmt = ($time_s > 0)
        ? sprintf('%02d:%02d', intdiv($time_s, 60), $time_s % 60)
        : 'N/A';

    $attempts[] = [
        'session_id'         => (int)$row['session_id'],
        'test_id'            => (int)$row['test_id'],
        'test_title'         => $row['test_title'],
        'category'           => $row['category'],
        'score'              => $score,
        'correct_count'      => (int)$row['correct_count'],
        'total_questions'    => (int)$row['total_questions'],
        'time_taken_seconds' => $time_s,
        'time_taken_fmt'     => $time_fmt,
        'pass_mark'          => $pass_mark,
        'passed'             => $passed,
        'status'             => $row['status'],
        'submitted_at'       => $row['submitted_at'],
    ];
}

$att_stmt->close();
$conn->close();

// ── Response ──────────────────────────────────────────────────────────────
json_out(true, [
    'statistics' => [
        'total_attempts' => $total_attempts,
        'average_score'  => $average_score,
        'passed'         => $passed_count,
        'has_data'       => ($total_attempts > 0),
    ],
    'attempts' => $attempts,
]);
