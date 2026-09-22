<?php
/**
 * backend/assessment/submit_test.php
 * Phase 5 — Stage 5.4
 *
 * Finalises a test session: calculates score server-side, updates test_sessions.
 *
 * Status mapping:
 *   Manual submission  → status = 'completed'
 *   Timer auto-submit  → status = 'expired'  (POST: auto=1)
 *
 * Score is ALWAYS calculated server-side from questions.correct_option.
 * The browser NEVER sends a score or correctness flag.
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

// ── Method guard ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(false, ['message' => 'Method not allowed.'], 405);
}

// ── Auth ──────────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    json_out(false, ['message' => 'Authentication required.'], 401);
}

$user_id    = (int)$_SESSION['user_id'];
$session_id = isset($_POST['session_id']) ? (int)$_POST['session_id'] : 0;
$is_auto    = isset($_POST['auto']) && $_POST['auto'] === '1';

if ($session_id <= 0) {
    json_out(false, ['message' => 'Invalid session ID.'], 400);
}

// ── DB ────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/../../backend/config.php';

// Verify session ownership and status
$stmt = $conn->prepare(
    "SELECT ts.id, ts.test_id, ts.status, ts.started_at,
            t.duration_minutes, t.total_questions, t.pass_mark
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

// If already finalised, return existing result (idempotent)
if ($session['status'] !== 'in_progress') {
    json_out(true, [
        'session_id'       => $session_id,
        'already_submitted' => true,
        'message'          => 'Test already submitted.',
    ]);
}

// ── Calculate time taken ──────────────────────────────────────────────────
$started_ts     = strtotime($session['started_at']);
$elapsed        = time() - $started_ts;
$duration_sec   = (int)$session['duration_minutes'] * 60;
$time_taken_sec = min($elapsed, $duration_sec);   // cap at allowed duration
$final_status   = $is_auto ? 'expired' : 'completed';

// ── Fetch all questions with correct_option ───────────────────────────────
$stmt = $conn->prepare(
    "SELECT id, correct_option
     FROM   questions
     WHERE  test_id = ?
     ORDER BY id ASC"
);
$stmt->bind_param('i', $session['test_id']);
$stmt->execute();
$q_result = $stmt->get_result();
$correct_map = [];   // question_id → correct_option
while ($row = $q_result->fetch_assoc()) {
    $correct_map[(int)$row['id']] = $row['correct_option'];
}
$stmt->close();

$total_questions = count($correct_map);

// ── Fetch saved answers ───────────────────────────────────────────────────
$stmt = $conn->prepare(
    "SELECT question_id, selected_option
     FROM   test_answers
     WHERE  session_id = ?"
);
$stmt->bind_param('i', $session_id);
$stmt->execute();
$a_result = $stmt->get_result();
$saved_answers = [];   // question_id → selected_option
while ($row = $a_result->fetch_assoc()) {
    $saved_answers[(int)$row['question_id']] = $row['selected_option'];
}
$stmt->close();

// ── Score calculation (server-side only) ──────────────────────────────────
$correct_count  = 0;
$answered_count = count($saved_answers);

foreach ($correct_map as $qid => $correct_opt) {
    if (isset($saved_answers[$qid]) && $saved_answers[$qid] === $correct_opt) {
        $correct_count++;
    }
}

$score_pct = $total_questions > 0
    ? round(($correct_count / $total_questions) * 100, 2)
    : 0.00;

$pass_mark = (float)$session['pass_mark'];
$passed    = ($score_pct >= $pass_mark);

// ── Re-evaluate and persist is_correct for all saved answers ──────────────
// (save_answer.php already does this per answer, but we ensure consistency)
foreach ($saved_answers as $qid => $selected) {
    if (isset($correct_map[$qid])) {
        $is_correct = ($selected === $correct_map[$qid]) ? 1 : 0;
        $upd = $conn->prepare(
            "UPDATE test_answers SET is_correct = ?
             WHERE session_id = ? AND question_id = ?"
        );
        $upd->bind_param('iii', $is_correct, $session_id, $qid);
        $upd->execute();
        $upd->close();
    }
}

// ── Update test_sessions ──────────────────────────────────────────────────
$stmt = $conn->prepare(
    "UPDATE test_sessions
     SET status            = ?,
         submitted_at      = NOW(),
         score             = ?,
         correct_count     = ?,
         total_questions   = ?,
         time_taken_seconds = ?
     WHERE id = ?"
);
$stmt->bind_param('sdiiii', $final_status, $score_pct, $correct_count, $total_questions, $time_taken_sec, $session_id);
$stmt->execute();
$stmt->close();
$conn->close();

json_out(true, [
    'session_id'      => $session_id,
    'score'           => $score_pct,
    'correct_count'   => $correct_count,
    'total_questions' => $total_questions,
    'answered_count'  => $answered_count,
    'unanswered_count'=> $total_questions - $answered_count,
    'passed'          => $passed,
    'status'          => $final_status,
]);
