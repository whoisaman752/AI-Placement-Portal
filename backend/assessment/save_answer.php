<?php
/**
 * backend/assessment/save_answer.php
 * Phase 5 — Stage 5.4
 *
 * Saves or updates the student's selected answer for one question.
 *
 * Security:
 *  - Authentication required.
 *  - Session must belong to the logged-in user.
 *  - Session must be in_progress.
 *  - Server checks time has not expired before accepting.
 *  - Question must belong to the session's test.
 *  - is_correct is determined SERVER-SIDE by comparing with questions.correct_option.
 *  - The browser NEVER sends or determines is_correct.
 *  - Uses INSERT … ON DUPLICATE KEY UPDATE (uq_answer_per_session_question).
 *  - Prepared statements throughout.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

function json_out(bool $ok, string $msg, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit();
}

// ── Method guard ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(false, 'Method not allowed.', 405);
}

// ── Auth ──────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    json_out(false, 'Authentication required.', 401);
}

$user_id = (int)$_SESSION['user_id'];

// ── Input validation ──────────────────────────────────────────────────────
$session_id  = isset($_POST['session_id'])    ? (int)$_POST['session_id']           : 0;
$question_id = isset($_POST['question_id'])   ? (int)$_POST['question_id']          : 0;
$selected    = isset($_POST['selected_option']) ? strtolower(trim($_POST['selected_option'])) : '';

if ($session_id <= 0 || $question_id <= 0) {
    json_out(false, 'Invalid session or question ID.', 400);
}

$valid_options = ['a', 'b', 'c', 'd'];
if (!in_array($selected, $valid_options, true)) {
    json_out(false, 'Invalid option. Must be a, b, c, or d.', 400);
}

// ── DB ────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/../../backend/config.php';

// Verify session ownership and in_progress status
$stmt = $conn->prepare(
    "SELECT ts.id, ts.test_id, ts.status, ts.started_at,
            t.duration_minutes
     FROM   test_sessions ts
     INNER JOIN tests t ON t.id = ts.test_id
     WHERE  ts.id = ? AND ts.user_id = ?"
);
$stmt->bind_param('ii', $session_id, $user_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$session) {
    json_out(false, 'Test session not found.', 404);
}

if ($session['status'] !== 'in_progress') {
    json_out(false, 'This test session is no longer active.', 403);
}

// ── Server-side time guard (10s grace period) ─────────────────────────────
$elapsed          = time() - strtotime($session['started_at']);
$duration_seconds = (int)$session['duration_minutes'] * 60;
if ($elapsed > $duration_seconds + 10) {
    json_out(false, 'Test time has expired. Answers can no longer be saved.', 403);
}

// ── Verify question belongs to this test ──────────────────────────────────
$stmt = $conn->prepare(
    "SELECT id, correct_option
     FROM   questions
     WHERE  id = ? AND test_id = ?"
);
$stmt->bind_param('ii', $question_id, $session['test_id']);
$stmt->execute();
$question = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$question) {
    json_out(false, 'Question not found for this test.', 404);
}

// ── Determine correctness server-side ─────────────────────────────────────
$is_correct = ($selected === $question['correct_option']) ? 1 : 0;

// ── Upsert answer ─────────────────────────────────────────────────────────
// uq_answer_per_session_question (session_id, question_id) is UNIQUE in schema.
$stmt = $conn->prepare(
    "INSERT INTO test_answers (session_id, question_id, selected_option, is_correct, answered_at)
     VALUES (?, ?, ?, ?, NOW())
     ON DUPLICATE KEY UPDATE
         selected_option = VALUES(selected_option),
         is_correct      = VALUES(is_correct),
         answered_at     = NOW()"
);
$stmt->bind_param('iisi', $session_id, $question_id, $selected, $is_correct);
$stmt->execute();
$stmt->close();
$conn->close();

json_out(true, 'Answer saved.', 200);
