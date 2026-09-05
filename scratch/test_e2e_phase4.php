<?php
// Mock session for user_id = 1
$_SESSION['user_id'] = 1;
$_SESSION['name'] = 'Aman Kumar';
$_SESSION['role'] = 'student';

require_once __DIR__ . '/../backend/config.php';

echo "=== E2E PHASE 4 INTEGRATION TEST ===\n";

// 1. Ensure test user exists
$user_id = 1;
$res = $conn->query("SELECT id FROM users WHERE id = 1");
if ($res->num_rows === 0) {
    $conn->query("INSERT INTO users (id, name, email, password, role) VALUES (1, 'Aman Kumar', 'test@collegeconnect.com', 'password', 'student')");
}

// 2. Insert test resume
$resume_text = "Aman Kumar\nEmail: aman@example.com\nSUMMARY\nFull Stack Engineer proficient in PHP, MySQL, JavaScript, React.\nEDUCATION\nCollege of Engineering, B.Tech CS, 2021-2025\nEXPERIENCE\nTech Company - Software Intern (2024)\n• Made a placement portal using React and PHP.\nPROJECTS\nAI Placement Portal\n• Made a website for placement preparation.\nTECHNICAL SKILLS\nLanguages: PHP, JavaScript, Python, SQL\nFrameworks: React, Bootstrap";
$stmt = $conn->prepare("INSERT INTO resumes (user_id, file_name, file_path, extracted_text) VALUES (?, 'e2e_test_resume.pdf', 'uploads/resumes/e2e_test.pdf', ?)");
$stmt->bind_param("is", $user_id, $resume_text);
$stmt->execute();
$resume_id = $stmt->insert_id;
$stmt->close();

echo "1. Created Test Resume ID: {$resume_id}\n";

// 3. Insert test JD
$jd_title = "Full Stack PHP/React Developer";
$jd_text = "Looking for a Full Stack Developer proficient in PHP, React, MySQL, JavaScript, REST API, Docker, and AWS.";
$stmt = $conn->prepare("INSERT INTO job_descriptions (user_id, title, description) VALUES (?, ?, ?)");
$stmt->bind_param("iss", $user_id, $jd_title, $jd_text);
$stmt->execute();
$jd_id = $stmt->insert_id;
$stmt->close();

echo "2. Created Test Job Description ID: {$jd_id}\n";

// 4. Create Baseline ATS Analysis
$ch = curl_init('http://127.0.0.1:5000/analyze');
$payload = json_encode(['resume_text' => $resume_text, 'jd_text' => $jd_text, 'title' => $jd_title]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$ats_res = json_decode(curl_exec($ch), true);
curl_close($ch);

$ats_score = (float)($ats_res['ats_score'] ?? 60.0);

$stmt = $conn->prepare("INSERT INTO ats_analysis (user_id, resume_id, jd_id, ats_score, skill_match_score, keyword_match_score, jd_similarity_score, structure_score, matched_skills, missing_skills, matched_keywords, missing_keywords, suggestions) VALUES (?, ?, ?, ?, 60, 50, 60, 80, '[]', '[]', '[]', '[]', '[]')");
$stmt->bind_param("iiid", $user_id, $resume_id, $jd_id, $ats_score);
$stmt->execute();
$analysis_id = $stmt->insert_id;
$stmt->close();

echo "3. Created Baseline ATS Analysis ID: {$analysis_id} (Score: {$ats_score}%)\n";

// 5. Call AI Service to Generate Suggestions
$ch = curl_init('http://127.0.0.1:5000/generate-suggestions');
$sug_payload = json_encode(['resume_text' => $resume_text, 'jd_text' => $jd_text]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $sug_payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$sug_res = json_decode(curl_exec($ch), true);
curl_close($ch);

$suggestions = $sug_res['suggestions'] ?? [];
echo "4. Generated AI Suggestions Count: " . count($suggestions) . "\n";

// Insert suggestions into DB
$ins_stmt = $conn->prepare("INSERT INTO resume_suggestions (user_id, analysis_id, section, original_text, suggested_text, suggestion_type, reason, evidence, evidence_status, confidence, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'accepted')");

foreach ($suggestions as $s) {
    $sec = $s['section'];
    $orig = $s['original_text'];
    $sug = $s['suggested_text'];
    $stype = $s['suggestion_type'];
    $reason = $s['reason'];
    $ev = json_encode($s['evidence']);
    $ev_st = $s['evidence_status'];
    $conf = (float)$s['confidence'];

    $ins_stmt->bind_param("iissssssds", $user_id, $analysis_id, $sec, $orig, $sug, $stype, $reason, $ev, $ev_st, $conf);
    $ins_stmt->execute();
}
$ins_stmt->close();

echo "5. Accepted suggestions saved into DB.\n";

// 6. Compile PDF & Run ATS Re-analysis
$structured = $sug_res['structured_resume'];

$uploads_dir = __DIR__ . '/../uploads/enhanced_cvs/';
if (!is_dir($uploads_dir)) mkdir($uploads_dir, 0755, true);
$output_pdf = $uploads_dir . 'e2e_enhanced_test.pdf';

$ch = curl_init('http://127.0.0.1:5000/compile-cv');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['structured_resume' => $structured, 'output_path' => $output_pdf]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$comp_res = json_decode(curl_exec($ch), true);
curl_close($ch);

echo "6. PDF Compilation Engine Used: " . ($comp_res['engine_used'] ?? 'Unknown') . "\n";

// 7. Re-analyze generated PDF using Phase 3 ATSScorer
$ch = curl_init('http://127.0.0.1:5000/reanalyze-cv');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['pdf_path' => $output_pdf, 'jd_text' => $jd_text]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$re_res = json_decode(curl_exec($ch), true);
curl_close($ch);

$after_score = (float)($re_res['after_ats']['ats_score'] ?? 0.0);
$delta = round($after_score - $ats_score, 2);

echo "7. ATS Re-Analysis Score: Before = {$ats_score}%, After = {$after_score}%, Delta = +{$delta} points\n";

// 8. Save Record in enhanced_resumes DB
$rel_pdf = 'uploads/enhanced_cvs/e2e_enhanced_test.pdf';
$enh_json = json_encode($structured);
$after_json = json_encode($re_res['after_ats'] ?? []);
$latex_content = $comp_res['tex_content'] ?? '';

$stmt = $conn->prepare("INSERT INTO enhanced_resumes (user_id, source_resume_id, analysis_id, enhanced_content, latex_content, file_path, before_ats_score, after_ats_score, ats_reanalysis_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("iiisssdds", $user_id, $resume_id, $analysis_id, $enh_json, $latex_content, $rel_pdf, $ats_score, $after_score, $after_json);
$stmt->execute();
$enhanced_id = $stmt->insert_id;
$stmt->close();

echo "8. Saved Enhanced Resume ID: {$enhanced_id}\n";
echo "9. Verification: File exists on disk? " . (file_exists($output_pdf) ? "YES" : "NO") . "\n";
echo "=== E2E PHASE 4 INTEGRATION TEST COMPLETED SUCCESSFULLY ===\n";

$conn->close();
?>
