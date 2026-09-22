<?php
require_once __DIR__ . '/../backend/config.php';

$resume_id = 907;
$r = $conn->query("SELECT extracted_text FROM resumes WHERE id = $resume_id LIMIT 1");
$row = $r->fetch_assoc();
$text = $row['extracted_text'] ?? '';
$jd = 'Full Stack Developer proficient in React, PHP, MySQL, JavaScript, REST API, Docker, AWS';

$ch = curl_init('http://127.0.0.1:5000/generate-suggestions');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['resume_text' => $text, 'jd_text' => $jd]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 60,
]);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP=$code\n";
$data = json_decode($resp, true);
if (!$data) {
    echo "Invalid JSON: " . substr($resp, 0, 500) . "\n";
    exit(1);
}

echo "suggestions=" . count($data['suggestions'] ?? []) . "\n";
echo "unsupported=" . count($data['unsupported_skills'] ?? []) . "\n";
$sr = $data['structured_resume'] ?? [];
echo "personal.name=" . ($sr['personal']['name'] ?? 'N/A') . "\n";
echo "education=" . count($sr['education'] ?? []) . "\n";
echo "experience=" . count($sr['experience'] ?? []) . "\n";
echo "projects=" . count($sr['projects'] ?? []) . "\n";
echo "skills.languages=" . count($sr['skills']['languages'] ?? []) . "\n";

if (!empty($data['suggestions'][0])) {
    echo "first_suggestion=" . json_encode($data['suggestions'][0]) . "\n";
}

// Test bind_param fix
$user_id = 9;
$analysis_id = 29;
$ins = $conn->prepare(
    "INSERT INTO resume_suggestions (user_id, analysis_id, section, original_text, suggested_text, suggestion_type, reason, evidence, evidence_status, confidence, status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
);
$s = $data['suggestions'][0] ?? null;
if ($s) {
    $sec = $s['section'];
    $orig = $s['original_text'];
    $sug = $s['suggested_text'];
    $stype = $s['suggestion_type'] ?? 'wording';
    $reason = $s['reason'] ?? '';
    $ev_json = json_encode($s['evidence'] ?? []);
    $ev_status = $s['evidence_status'] ?? 'SUPPORTED';
    $conf = (float)($s['confidence'] ?? 1.0);
    $ins->bind_param("iissssssd", $user_id, $analysis_id, $sec, $orig, $sug, $stype, $reason, $ev_json, $ev_status, $conf);
    if ($ins->execute()) {
        echo "DB insert OK id=" . $ins->insert_id . "\n";
        $conn->query("DELETE FROM resume_suggestions WHERE id = " . $ins->insert_id);
    } else {
        echo "DB insert FAIL: " . $ins->error . "\n";
    }
}
$conn->close();
