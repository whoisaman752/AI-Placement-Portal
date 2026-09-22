<?php
/**
 * backend/assessment/get_questions.php
 * Phase 5 — Stage 5.4
 *
 * Returns ordered questions for a valid in-progress test session.
 * Also returns previously saved answers so the UI can restore state.
 *
 * NEVER returns correct_option or explanation.
 * Uses prepared statements throughout.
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

// Verify session ownership and status
$stmt = $conn->prepare(
    "SELECT ts.id, ts.test_id, ts.status, ts.started_at,
            t.title, t.duration_minutes, t.total_questions, t.pass_mark
     FROM   test_sessions ts
     INNER JOIN tests t ON t.id = ts.test_id
     WHERE  ts.id = ? AND ts.user_id = ?"
);
$stmt->bind_param('ii', $session_id, $user_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    json_out(false, ['message' => 'Test session not found.'], 404);
}

if ($session['status'] !== 'in_progress') {
    json_out(false, ['message' => 'This test session is no longer active.'], 403);
}

// ── Load questions (no correct_option, no explanation) ────────────────────
$stmt = $conn->prepare(
    "SELECT id, question_text, option_a, option_b, option_c, option_d
     FROM   questions
     WHERE  test_id = ?
     ORDER BY id ASC"
);
$stmt->bind_param('i', $session['test_id']);
$stmt->execute();
$q_result = $stmt->get_result();

$questions = [];
$num = 1;
while ($row = $q_result->fetch_assoc()) {
    $questions[] = [
        'id'            => (int)$row['id'],
        'num'           => $num++,
        'question_text' => $row['question_text'],
        'option_a'      => $row['option_a'],
        'option_b'      => $row['option_b'],
        'option_c'      => $row['option_c'],
        'option_d'      => $row['option_d'],
    ];
}
$stmt->close();

// ── Load saved answers for this session ───────────────────────────────────
$stmt = $conn->prepare(
    "SELECT question_id, selected_option
     FROM   test_answers
     WHERE  session_id = ?"
);
$stmt->bind_param('i', $session_id);
$stmt->execute();
$a_result = $stmt->get_result();

$saved_answers = new stdClass();   // JSON object: { "question_id": "option" }
while ($row = $a_result->fetch_assoc()) {
    $qid = (string)(int)$row['question_id'];
    $saved_answers->$qid = $row['selected_option'];
}
$stmt->close();
$conn->close();

json_out(true, [
    'questions'     => $questions,
    'saved_answers' => $saved_answers,
    'session' => [
        'id'               => (int)$session['id'],
        'started_at_ts'    => strtotime($session['started_at']),
        'duration_seconds' => (int)$session['duration_minutes'] * 60,
    ],
    'test' => [
        'title'            => $session['title'],
        'duration_minutes' => (int)$session['duration_minutes'],
        'total_questions'  => (int)$session['total_questions'],
        'pass_mark'        => (float)$session['pass_mark'],
    ],
]);
