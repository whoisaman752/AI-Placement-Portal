<?php
require __DIR__ . '/../backend/config.php';

echo "=== TESTS TABLE ===\n";
$res = $conn->query('SELECT id, title, category_id, duration_minutes, total_questions, pass_mark, is_active FROM tests ORDER BY id');
if ($res) while ($r = $res->fetch_assoc()) echo json_encode($r) . "\n";

echo "\n=== QUESTIONS (first 3 per test) ===\n";
$res = $conn->query('SELECT id, test_id, LEFT(question_text,50) AS q FROM questions ORDER BY test_id, id LIMIT 20');
if ($res) while ($r = $res->fetch_assoc()) echo "test:{$r['test_id']} q_id:{$r['id']} | {$r['q']}\n";

echo "\n=== TEST_SESSIONS SCHEMA ===\n";
$res = $conn->query('DESCRIBE test_sessions');
if ($res) while ($r = $res->fetch_assoc()) echo $r['Field'] . ' | ' . $r['Type'] . ' | ' . $r['Null'] . ' | default:' . $r['Default'] . "\n";

echo "\n=== TEST_ANSWERS SCHEMA ===\n";
$res = $conn->query('DESCRIBE test_answers');
if ($res) while ($r = $res->fetch_assoc()) echo $r['Field'] . ' | ' . $r['Type'] . ' | ' . $r['Null'] . ' | default:' . $r['Default'] . "\n";

echo "\n=== CATEGORIES ===\n";
$res = $conn->query('SELECT id, name FROM test_categories');
if ($res) while ($r = $res->fetch_assoc()) echo "ID:{$r['id']} {$r['name']}\n";

$conn->close();
echo "=== DONE ===\n";
?>
