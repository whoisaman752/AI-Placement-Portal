<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== TABLES IN DATABASE ===\n";
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_array()) {
    echo "- " . $row[0] . "\n";
}

echo "\n=== USERS TABLE COLUMNS ===\n";
$res = $conn->query("DESCRIBE users");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo sprintf("%-20s %-20s %-10s %-10s %-10s\n", $row['Field'], $row['Type'], $row['Null'], $row['Key'], var_export($row['Default'], true));
    }
} else {
    echo "Error describing users table: " . $conn->error . "\n";
}

echo "\n=== EXPERIENCES TABLE COLUMNS ===\n";
$res = $conn->query("DESCRIBE experiences");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo sprintf("%-20s %-20s %-10s %-10s %-10s\n", $row['Field'], $row['Type'], $row['Null'], $row['Key'], var_export($row['Default'], true));
    }
} else {
    echo "Error describing experiences table: " . $conn->error . "\n";
}

$conn->close();
?>
