<?php
require_once __DIR__ . '/../backend/config.php';
$r = $conn->query("SELECT extracted_text FROM resumes WHERE id = 910");
$text = $r->fetch_assoc()['extracted_text'];

$ch = curl_init('http://127.0.0.1:5000/structure-resume');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['resume_text' => $text]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
]);
$resp = curl_exec($ch);
curl_close($ch);
$data = json_decode($resp, true);
$sr = $data['structured_resume'] ?? [];
echo "name=" . ($sr['personal']['name'] ?? '') . "\n";
echo "education=" . count($sr['education'] ?? []) . "\n";
echo "experience=" . count($sr['experience'] ?? []) . "\n";
echo "projects=" . count($sr['projects'] ?? []) . "\n";
echo "skills langs=" . count($sr['skills']['languages'] ?? []) . "\n";
echo json_encode($sr, JSON_PRETTY_PRINT);
$conn->close();
