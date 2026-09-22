<?php
/**
 * backend/assessment/get_tests.php
 * Phase 5 — Stage 5.3
 *
 * Returns active tests for the authenticated student.
 * Joined with test_categories for category name.
 * Uses prepared statements — no raw user input in SQL.
 * NEVER returns correct_option, question data, or user passwords.
 */

// ── Bootstrap ────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// Helper: send JSON response and exit
function json_response(bool $success, $data, int $http_code = 200): void {
    http_response_code($http_code);
    if ($success) {
        echo json_encode(['success' => true, 'tests' => $data], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => false, 'error'  => $data], JSON_UNESCAPED_UNICODE);
    }
    exit();
}

// ── Authentication guard ─────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    json_response(false, 'Unauthenticated. Please log in to access assessments.', 401);
}

$user_id = (int)$_SESSION['user_id'];

// ── Database ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/../../backend/config.php';

// ── Query: active tests joined with categories ───────────────────────────
// Columns deliberately chosen — correct_option and question details excluded.
$sql = "
    SELECT
        t.id,
        tc.name        AS category,
        t.title,
        t.description,
        t.duration_minutes,
        t.total_questions,
        t.pass_mark
    FROM tests t
    INNER JOIN test_categories tc ON t.category_id = tc.id
    WHERE t.is_active = 1
    ORDER BY tc.name ASC, t.title ASC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    json_response(false, 'Database error. Please try again later.', 500);
}

$stmt->execute();
$result = $stmt->get_result();

$tests = [];
while ($row = $result->fetch_assoc()) {
    $tests[] = [
        'id'               => (int)$row['id'],
        'category'         => htmlspecialchars($row['category'],    ENT_QUOTES, 'UTF-8'),
        'title'            => htmlspecialchars($row['title'],        ENT_QUOTES, 'UTF-8'),
        'description'      => htmlspecialchars($row['description'],  ENT_QUOTES, 'UTF-8'),
        'duration_minutes' => (int)$row['duration_minutes'],
        'total_questions'  => (int)$row['total_questions'],
        'pass_mark'        => (float)$row['pass_mark'],
    ];
}

$stmt->close();
$conn->close();

json_response(true, $tests, 200);
