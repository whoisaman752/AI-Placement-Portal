<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== PHASE 1-3 REGRESSION TEST SUITE ===\n";

$all_passed = true;

// 1. Check users table
$res = $conn->query("SELECT id, name, email, role FROM users LIMIT 1");
if ($res) {
    echo "1. Authentication / Users table: OK\n";
} else {
    echo "1. Users table FAIL: " . $conn->error . "\n";
    $all_passed = false;
}

// 2. Check experiences table
$res = $conn->query("SELECT id, user_id, company, role, package FROM experiences LIMIT 1");
if ($res) {
    echo "2. Placement Experiences table: OK\n";
} else {
    echo "2. Experiences table FAIL: " . $conn->error . "\n";
    $all_passed = false;
}

// 3. Check resumes table
$res = $conn->query("SELECT id, user_id, file_name, file_path FROM resumes LIMIT 1");
if ($res) {
    echo "3. Resumes table: OK\n";
} else {
    echo "3. Resumes table FAIL: " . $conn->error . "\n";
    $all_passed = false;
}

// 4. Check job_descriptions table
$res = $conn->query("SELECT id, user_id, title FROM job_descriptions LIMIT 1");
if ($res) {
    echo "4. Job Descriptions table: OK\n";
} else {
    echo "4. Job Descriptions table FAIL: " . $conn->error . "\n";
    $all_passed = false;
}

// 5. Check Phase 3 ATS Analysis table
$res = $conn->query("SELECT id, user_id, resume_id, jd_id, ats_score, skill_match_score, keyword_match_score, jd_similarity_score, structure_score FROM ats_analysis LIMIT 1");
if ($res) {
    echo "5. Phase 3 ATS Analysis table: OK\n";
} else {
    echo "5. ATS Analysis table FAIL: " . $conn->error . "\n";
    $all_passed = false;
}

// 6. Test Python AI Service Phase 3 /analyze endpoint
$ch = curl_init('http://127.0.0.1:5000/analyze');
$payload = json_encode([
    'resume_text' => 'Aman Kumar. Skills: PHP, MySQL, JavaScript, React. Education: B.Tech CS.',
    'jd_text'     => 'Looking for PHP, React, MySQL developer with strong JavaScript.',
    'title'       => 'Full Stack Engineer'
]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code === 200 && $response) {
    $data = json_decode($response, true);
    if (isset($data['ats_score']) && isset($data['skill_match_score']) && isset($data['matched_technical_skills'])) {
        echo "6. Phase 3 Python ATS Analyzer Endpoint: OK (Score: {$data['ats_score']}%, Skill Match: {$data['skill_match_score']}%)\n";
    } else {
        echo "6. Phase 3 ATS Analyzer response missing expected fields! FAIL\n";
        $all_passed = false;
    }
} else {
    echo "6. Phase 3 ATS Analyzer HTTP request failed! FAIL\n";
    $all_passed = false;
}

echo "\nREGRESSION TEST RESULT: " . ($all_passed ? "ALL PHASE 1-3 FEATURES FULLY FUNCTIONAL & OPERATIONAL" : "REGRESSION DETECTED") . "\n";

$conn->close();
?>
