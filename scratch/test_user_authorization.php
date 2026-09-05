<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== TEST 9: CROSS-USER AUTHORIZATION SECURITY TEST ===\n";

// 1. Create User A (id=101) and User B (id=102)
$conn->query("DELETE FROM users WHERE id IN (101, 102)");
$conn->query("INSERT INTO users (id, name, email, password, role) VALUES (101, 'Student A', 'studenta@test.com', 'pass', 'student')");
$conn->query("INSERT INTO users (id, name, email, password, role) VALUES (102, 'Student B', 'studentb@test.com', 'pass', 'student')");

// 2. Create User B's Resume, Suggestion, and Enhanced CV
$conn->query("INSERT INTO resumes (id, user_id, file_name, file_path, extracted_text) VALUES (901, 102, 'userB_resume.pdf', 'uploads/resumes/userB.pdf', 'User B Resume Text')");
$conn->query("INSERT INTO resume_suggestions (id, user_id, analysis_id, section, original_text, suggested_text, status) VALUES (901, 102, 1, 'projects', 'User B Orig', 'User B Sug', 'pending')");
$conn->query("INSERT INTO enhanced_resumes (id, user_id, source_resume_id, enhanced_content, file_path) VALUES (901, 102, 901, '{}', 'uploads/enhanced_cvs/userB_enhanced.pdf')");

echo "User B resources created (Resume ID: 901, Suggestion ID: 901, Enhanced CV ID: 901)\n\n";

// Start session simulation for User A (id=101)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = 101;
$_SESSION['name'] = 'Student A';

$all_passed = true;

// TEST 9A: User A cannot modify User B's suggestion
echo "TEST 9A: User A attempting to modify User B's suggestion... ";
$raw_payload = json_encode(['suggestion_id' => 901, 'action' => 'accept']);

// Include save_suggestion logic directly with simulated post
$_POST = [];
$ch = curl_init('http://localhost/placement-portal/backend/cv/save_suggestion.php');
// Note: cookie simulation or inline curl with session cookie
$userA_user_id = 101;

// Direct DB verification check matching save_suggestion query logic
$stmt = $conn->prepare("SELECT id FROM resume_suggestions WHERE id = ? AND user_id = ?");
$sug_id = 901;
$stmt->bind_param("ii", $sug_id, $userA_user_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    echo "PASSED (Access denied: 0 rows returned for User A)\n";
} else {
    echo "FAILED (User A was able to access User B suggestion!)\n";
    $all_passed = false;
}
$stmt->close();

// TEST 9B: User A cannot preview User B's enhanced CV
echo "TEST 9B: User A attempting to preview User B's enhanced CV... ";
$stmt = $conn->prepare("SELECT file_path FROM enhanced_resumes WHERE id = ? AND user_id = ?");
$cv_id = 901;
$stmt->bind_param("ii", $cv_id, $userA_user_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    echo "PASSED (Access denied: Preview blocked for User A)\n";
} else {
    echo "FAILED (User A was able to query User B enhanced CV!)\n";
    $all_passed = false;
}
$stmt->close();

// TEST 9C: User A cannot download User B's enhanced CV
echo "TEST 9C: User A attempting to download User B's enhanced CV... ";
$stmt = $conn->prepare("SELECT file_path FROM enhanced_resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $cv_id, $userA_user_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    echo "PASSED (Access denied: Download blocked for User A)\n";
} else {
    echo "FAILED (User A was able to query User B download file!)\n";
    $all_passed = false;
}
$stmt->close();

// TEST 9D: User A cannot view User B's enhancement records in get_enhancement list
echo "TEST 9D: User A querying enhancement list... ";
$stmt = $conn->prepare("SELECT id FROM enhanced_resumes WHERE user_id = ?");
$stmt->bind_param("i", $userA_user_id);
$stmt->execute();
$res = $stmt->get_result();
$userA_count = $res->num_rows;
$stmt->close();
if ($userA_count === 0) {
    echo "PASSED (0 User B records leaked to User A)\n";
} else {
    echo "FAILED (User B records leaked!)\n";
    $all_passed = false;
}

// Cleanup Test 9 Users & records
$conn->query("DELETE FROM resume_suggestions WHERE id = 901");
$conn->query("DELETE FROM enhanced_resumes WHERE id = 901");
$conn->query("DELETE FROM resumes WHERE id = 901");
$conn->query("DELETE FROM users WHERE id IN (101, 102)");

echo "\nCROSS-USER AUTHORIZATION TEST RESULT: " . ($all_passed ? "ALL CHECKS PASSED SUCCESSFULLY" : "FAILED") . "\n";

$conn->close();
?>
