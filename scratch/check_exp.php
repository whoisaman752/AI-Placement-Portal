<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== EXPERIENCE RECORDS ===\n";
$res = $conn->query("SELECT id, user_id, company, role, placement_year, academic_year, package FROM experiences");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo sprintf("Exp ID: %d | User ID: %d | Company: %s | Role: %s | Year: %s | Package: %s\n",
            $row['id'], $row['user_id'], $row['company'], $row['role'], $row['placement_year'], var_export($row['package'], true));
    }
}
$conn->close();
?>
