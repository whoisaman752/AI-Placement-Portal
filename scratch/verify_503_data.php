<?php
require __DIR__ . '/../backend/config.php';
echo "=== Tests ===\n";
$r = $conn->query("SELECT t.id, tc.name as category, t.title, t.duration_minutes, t.total_questions, t.pass_mark, t.is_active FROM tests t JOIN test_categories tc ON t.category_id = tc.id ORDER BY t.id");
while ($row = $r->fetch_assoc()) {
    echo "  ID:{$row['id']} [{$row['category']}] {$row['title']} | {$row['duration_minutes']}min | {$row['total_questions']}Qs | pass:{$row['pass_mark']}% | active:{$row['is_active']}\n";
}
echo "\n=== Questions per test ===\n";
$r = $conn->query("SELECT t.title, COUNT(q.id) as cnt, GROUP_CONCAT(DISTINCT q.difficulty) as diffs FROM questions q JOIN tests t ON q.test_id = t.id GROUP BY t.id");
while ($row = $r->fetch_assoc()) {
    echo "  {$row['title']}: {$row['cnt']} questions (difficulties: {$row['diffs']})\n";
}
echo "\n=== Total questions ===\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM questions");
echo "  " . $r->fetch_assoc()['c'] . " total\n";
$conn->close();
