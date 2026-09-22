<?php
require __DIR__ . '/../backend/config.php';

// 1. Admin users
echo "=== Admin users in users table ===\n";
$r = $conn->query("SELECT id, name, email, role FROM users WHERE role = 'admin' ORDER BY id");
if ($r && $r->num_rows > 0) {
    while ($row = $r->fetch_assoc()) {
        echo "  ID:{$row['id']} | {$row['name']} | {$row['email']} | {$row['role']}\n";
    }
} else {
    echo "  NONE — will use NULL for created_by_admin_id\n";
}

// 2. test_categories IDs
echo "\n=== test_categories ===\n";
$r = $conn->query("SELECT id, name FROM test_categories ORDER BY id");
while ($row = $r->fetch_assoc()) {
    echo "  ID:{$row['id']} | {$row['name']}\n";
}

// 3. Migration 003 check
$m003 = __DIR__ . '/../database/migrations/003_seed_assessment_demo_data.sql';
echo "\n=== Migration 003 exists? ===\n";
echo file_exists($m003) ? "YES — STOP\n" : "NO — safe to create\n";

// 4. Existing tests/questions (to avoid duplicates)
echo "\n=== Existing tests count ===\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM tests");
echo "  " . $r->fetch_assoc()['c'] . " tests\n";

echo "\n=== Existing questions count ===\n";
$r = $conn->query("SELECT COUNT(*) AS c FROM questions");
echo "  " . $r->fetch_assoc()['c'] . " questions\n";

$conn->close();
