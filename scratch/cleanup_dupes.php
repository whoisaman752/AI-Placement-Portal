<?php
require __DIR__ . '/../backend/config.php';

echo "=== Cleaning duplicate tests ===\n";

// Keep the lowest ID for each title, remove the rest
// First check questions linked to duplicates
$r = $conn->query("SELECT id, title FROM tests ORDER BY id");
$seen = [];
$to_delete = [];
while ($row = $r->fetch_assoc()) {
    if (in_array($row['title'], $seen)) {
        $to_delete[] = (int)$row['id'];
    } else {
        $seen[] = $row['title'];
    }
}

echo "Duplicate test IDs to remove: " . implode(', ', $to_delete) . "\n";

// Remove questions attached to duplicate tests first (FK restrict)
foreach ($to_delete as $tid) {
    $conn->query("DELETE FROM questions WHERE test_id = $tid");
    echo "  Deleted questions for test_id=$tid: {$conn->affected_rows} rows\n";
}

// Remove duplicate tests
foreach ($to_delete as $tid) {
    $conn->query("DELETE FROM tests WHERE id = $tid");
    echo "  Deleted test id=$tid: {$conn->affected_rows} rows\n";
}

// Add UNIQUE constraint on tests.title to prevent future duplicates
echo "\n=== Adding UNIQUE constraint on tests.title ===\n";
$check = $conn->query("SHOW INDEX FROM tests WHERE Key_name = 'uq_tests_title'");
if ($check->num_rows === 0) {
    $conn->query("ALTER TABLE tests ADD UNIQUE KEY uq_tests_title (title(255))");
    echo "  UNIQUE KEY added: " . ($conn->error ?: "OK") . "\n";
} else {
    echo "  UNIQUE KEY already exists.\n";
}

// Final state
echo "\n=== Final tests ===\n";
$r = $conn->query("SELECT t.id, tc.name as cat, t.title FROM tests t JOIN test_categories tc ON t.category_id = tc.id ORDER BY t.id");
while ($row = $r->fetch_assoc()) {
    echo "  ID:{$row['id']} [{$row['cat']}] {$row['title']}\n";
}

echo "\n=== Total questions ===\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM questions");
echo "  " . $r->fetch_assoc()['c'] . "\n";

$conn->close();
