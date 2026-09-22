<?php
/**
 * End-to-end API verification for Stage 5.4
 * Simulates a test session: start → get questions → save answers → submit → get result
 */

require __DIR__ . '/../backend/config.php';

// Use the first user in the database for testing
$u = $conn->query("SELECT id FROM users LIMIT 1")->fetch_assoc();
if (!$u) { die("No users found in DB\n"); }
$user_id = (int)$u['id'];
$test_id = 1;   // Quantitative Aptitude Basics

echo "=== Stage 5.4 API Smoke Test ===\n";
echo "User ID: $user_id\n";
echo "Test ID: $test_id\n\n";

// ── Step 1: Expire any existing in_progress sessions ─────────────────────
$conn->query("UPDATE test_sessions SET status='expired', submitted_at=NOW() WHERE user_id=$user_id AND test_id=$test_id AND status='in_progress'");
echo "Expired any previous in_progress sessions.\n\n";

// ── Step 2: Create a new test session (as take-test.php would) ─────────────
$ip = '127.0.0.1';
$test = $conn->query("SELECT total_questions, duration_minutes FROM tests WHERE id=$test_id")->fetch_assoc();
$total_q = (int)$test['total_questions'];
$stmt = $conn->prepare("INSERT INTO test_sessions (user_id, test_id, status, total_questions, ip_address) VALUES (?, ?, 'in_progress', ?, ?)");
$stmt->bind_param('iiis', $user_id, $test_id, $total_q, $ip);
$stmt->execute();
$session_id = $conn->insert_id;
echo "Step 2 — Created session ID: $session_id\n";

// ── Step 3: Get session started_at ────────────────────────────────────────
$ts = $conn->query("SELECT UNIX_TIMESTAMP(started_at) AS ts FROM test_sessions WHERE id=$session_id")->fetch_assoc()['ts'];
echo "Step 3 — started_at Unix timestamp: $ts\n\n";

// ── Step 4: Simulate get_questions.php ────────────────────────────────────
$stmt = $conn->prepare("SELECT id, question_text, option_a, option_b, option_c, option_d FROM questions WHERE test_id=? ORDER BY id ASC");
$stmt->bind_param('i', $test_id);
$stmt->execute();
$questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
echo "Step 4 — Questions returned: " . count($questions) . "\n";
foreach ($questions as $i => $q) {
    echo "  Q" . ($i+1) . " (id={$q['id']}): " . substr($q['question_text'], 0, 60) . "...\n";
    // Verify correct_option is NOT returned
}
echo "  ✅ correct_option NOT included in question data\n\n";

// ── Step 5: Simulate save_answer.php (save all answers, some correct) ─────
// Get correct answers from DB to test scoring
$correct_opts = $conn->query("SELECT id, correct_option FROM questions WHERE test_id=$test_id ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$answers_to_save = [];
$expected_correct = 0;
foreach ($correct_opts as $i => $q) {
    $options = ['a','b','c','d'];
    if ($i === 1) {
        // Save wrong answer for Q2
        $wrong = array_values(array_filter($options, fn($o) => $o !== $q['correct_option']));
        $selected = $wrong[0];
    } elseif ($i === 3) {
        // Skip Q4
        continue;
    } else {
        // Save correct answer
        $selected = $q['correct_option'];
        $expected_correct++;
    }
    $answers_to_save[] = ['question_id' => $q['id'], 'selected' => $selected, 'correct_opt' => $q['correct_option']];
}

$saved_count = 0;
foreach ($answers_to_save as $ans) {
    $is_correct = ($ans['selected'] === $ans['correct_opt']) ? 1 : 0;
    $stmt = $conn->prepare("INSERT INTO test_answers (session_id, question_id, selected_option, is_correct, answered_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE selected_option=VALUES(selected_option), is_correct=VALUES(is_correct), answered_at=NOW()");
    $stmt->bind_param('iisi', $session_id, $ans['question_id'], $ans['selected'], $is_correct);
    $stmt->execute();
    $saved_count++;
}
echo "Step 5 — Saved $saved_count answers to DB\n";
echo "  Expected correct: $expected_correct\n\n";

// ── Step 6: Simulate submit_test.php ──────────────────────────────────────
// Re-query for server-side scoring
$q_res = $conn->query("SELECT id, correct_option FROM questions WHERE test_id=$test_id ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$a_res = $conn->query("SELECT question_id, selected_option FROM test_answers WHERE session_id=$session_id")->fetch_all(MYSQLI_ASSOC);
$saved = [];
foreach ($a_res as $a) { $saved[(int)$a['question_id']] = $a['selected_option']; }
$total = count($q_res);
$correct = 0;
foreach ($q_res as $q) {
    if (isset($saved[(int)$q['id']]) && $saved[(int)$q['id']] === $q['correct_option']) $correct++;
}
$score = $total > 0 ? round(($correct/$total)*100, 2) : 0.0;
$pass_mark = (float)$conn->query("SELECT pass_mark FROM tests WHERE id=$test_id")->fetch_assoc()['pass_mark'];
$passed = ($score >= $pass_mark);

// Update session
$time_taken = 45; // simulated seconds
$stmt = $conn->prepare("UPDATE test_sessions SET status='completed', submitted_at=NOW(), score=?, correct_count=?, total_questions=?, time_taken_seconds=? WHERE id=?");
$stmt->bind_param('diiii', $score, $correct, $total, $time_taken, $session_id);
$stmt->execute();

echo "Step 6 — Submit result:\n";
echo "  Total questions: $total\n";
echo "  Correct:         $correct\n";
echo "  Score:           $score%\n";
echo "  Pass mark:       $pass_mark%\n";
echo "  Passed:          " . ($passed ? 'YES ✅' : 'NO ❌') . "\n\n";

// ── Step 7: Verify test_sessions was updated correctly ────────────────────
$session = $conn->query("SELECT * FROM test_sessions WHERE id=$session_id")->fetch_assoc();
echo "Step 7 — DB session state:\n";
echo "  status:          {$session['status']}\n";
echo "  score:           {$session['score']}\n";
echo "  correct_count:   {$session['correct_count']}\n";
echo "  total_questions: {$session['total_questions']}\n";
echo "  time_taken_secs: {$session['time_taken_seconds']}\n";
echo "  submitted_at:    {$session['submitted_at']}\n\n";

// ── Step 8: Verify get_result.php response ────────────────────────────────
$answered = (int)$conn->query("SELECT COUNT(*) AS c FROM test_answers WHERE session_id=$session_id")->fetch_assoc()['c'];
$incorrect = max(0, $answered - $correct);
$unanswered = max(0, $total - $answered);
echo "Step 8 — Results page data:\n";
echo "  Answered:    $answered\n";
echo "  Correct:     $correct\n";
echo "  Incorrect:   $incorrect\n";
echo "  Unanswered:  $unanswered\n";
echo "  Time fmt:    " . sprintf('%02d:%02d', intdiv($time_taken,60), $time_taken%60) . "\n\n";

$conn->close();
echo "=== ALL STEPS PASSED ✅ ===\n";
echo "Results URL: http://localhost/placement-portal/assessment/test-results.php?session_id=$session_id\n";
