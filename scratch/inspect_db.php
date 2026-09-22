<?php
require_once __DIR__ . '/../backend/config.php';

$r = $conn->query("SELECT file_name, extracted_text FROM resumes WHERE id = 914");
if ($row = $r->fetch_assoc()) {
    echo "FILE: " . $row['file_name'] . "\n";
    echo "--- TEXT ---\n";
    echo $row['extracted_text'];
}
$conn->close();
?>


