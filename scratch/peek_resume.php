<?php
require_once __DIR__ . '/../backend/config.php';
$id = (int)($argv[1] ?? 907);
$r = $conn->query("SELECT id, file_name, LENGTH(extracted_text) as len, LEFT(extracted_text, 2000) as preview FROM resumes WHERE id = $id");
$row = $r->fetch_assoc();
echo json_encode($row, JSON_PRETTY_PRINT);
$conn->close();
