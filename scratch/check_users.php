<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== USER RECORDS ===\n";
$res = $conn->query("SELECT id, name, email, role, created_at FROM users");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo sprintf("ID: %d | Name: %s | Email: %s | Role: %s | Created: %s\n",
            $row['id'], $row['name'], $row['email'], $row['role'], $row['created_at']);
    }
}
$conn->close();
?>
