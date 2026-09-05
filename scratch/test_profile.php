<?php
// ─── Test Script: Validate profile.php behavior ───────────────────────────
// Runs critical tests by parsing profile.php logic directly.

echo "=== CollegeConnect profile.php Test Suite ===\n\n";

// Load config so we can query DB
require_once __DIR__ . '/../backend/config.php';

$passed = 0;
$failed = 0;

function testOk(string $name): void {
    global $passed;
    echo "  [PASS] $name\n";
    $passed++;
}

function testFail(string $name, string $detail = ''): void {
    global $failed;
    echo "  [FAIL] $name" . ($detail ? ": $detail" : '') . "\n";
    $failed++;
}

// ──────────────────────────────────────────────────────────────────────────
// TEST 1: profile.php exists
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 1: File Existence ─────────────────────────────────────────────\n";
$profilePath = __DIR__ . '/../profile.php';
file_exists($profilePath) ? testOk("profile.php exists") : testFail("profile.php exists");

// ──────────────────────────────────────────────────────────────────────────
// TEST 2: Syntax Check
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 2: PHP Syntax ─────────────────────────────────────────────────\n";
$syntaxOutput = shell_exec("C:\\xampp\\php\\php.exe -l " . escapeshellarg($profilePath) . " 2>&1");
strpos($syntaxOutput, 'No syntax errors') !== false
    ? testOk("No PHP syntax errors")
    : testFail("PHP syntax check", trim($syntaxOutput));

// ──────────────────────────────────────────────────────────────────────────
// TEST 3: Auth check — profile.php must check $_SESSION['user_id']
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 3: Auth Check in Source ──────────────────────────────────────\n";
$source = file_get_contents($profilePath);

strpos($source, "\$_SESSION['user_id']") !== false
    ? testOk("References \$_SESSION['user_id']")
    : testFail("References \$_SESSION['user_id']");

// Must redirect to login.php when not logged in
preg_match('/if\s*\(!isset\(\s*\$_SESSION\[.user_id.\]\s*\)\)/', $source, $m)
    ? testOk("Has !isset(\$_SESSION['user_id']) check")
    : testFail("Has !isset(\$_SESSION['user_id']) check");

strpos($source, 'header("Location: login.php")') !== false || strpos($source, "header('Location: login.php')") !== false
    ? testOk("Redirects to login.php when unauthenticated")
    : testFail("Redirects to login.php when unauthenticated");

// ──────────────────────────────────────────────────────────────────────────
// TEST 4: No GET/POST user ID — user ID ONLY from session
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 4: No URL-Based User ID ──────────────────────────────────────\n";
$hasBadGetId  = preg_match('/\$_GET\s*\[\s*[\'"]user_id[\'"]\s*\]/', $source);
$hasBadPostId = preg_match('/\$_POST\s*\[\s*[\'"]user_id[\'"]\s*\]/', $source);
$hasBadGetId  ? testFail("No \$_GET['user_id'] usage") : testOk("No \$_GET['user_id'] usage");
$hasBadPostId ? testFail("No \$_POST['user_id'] usage") : testOk("No \$_POST['user_id'] usage");

// ──────────────────────────────────────────────────────────────────────────
// TEST 5: Prepared statements used
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 5: Prepared Statements ───────────────────────────────────────\n";
$prepCount = substr_count($source, '->prepare(');
$prepCount >= 3
    ? testOk("Uses prepared statements (found $prepCount prepare() calls)")
    : testFail("Uses prepared statements (found only $prepCount prepare() calls, expected ≥3)");

// ──────────────────────────────────────────────────────────────────────────
// TEST 6: Output escaping
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 6: Output Escaping ───────────────────────────────────────────\n";
strpos($source, 'htmlspecialchars') !== false || strpos($source, 'function esc(') !== false
    ? testOk("Uses htmlspecialchars / esc() helper")
    : testFail("Uses htmlspecialchars / esc() helper");

// ──────────────────────────────────────────────────────────────────────────
// TEST 7: Role NOT in edit form POST targets
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 7: Role Not Editable via POST ────────────────────────────────\n";
// The UPDATE statement must NOT include role
preg_match('/UPDATE\s+users\s+SET\s+([^;]+)WHERE/', $source, $upd);
$updateClause = $upd[1] ?? '';
if (stripos($updateClause, 'role') !== false) {
    testFail("UPDATE statement does NOT update role", "Found 'role' in UPDATE: $updateClause");
} else {
    testOk("UPDATE statement does NOT include role");
}

// There must be no <input> for role in the edit form
$editFormSection = '';
if (preg_match('/edit_profile_form(.*?)edit_profile-btn|edit-profile-form(.*?)<\/form>/si', $source, $ef)) {
    $editFormSection = $ef[0];
}
$hasRoleInput = preg_match('/<input[^>]+name=["\']role["\']/', $source);
$hasRoleInput
    ? testFail("No editable role <input> in profile form")
    : testOk("No editable role <input> in profile form");

// ──────────────────────────────────────────────────────────────────────────
// TEST 8: Server-side validation for name and email
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 8: Server-Side Validation ────────────────────────────────────\n";
strpos($source, 'FILTER_VALIDATE_EMAIL') !== false
    ? testOk("Email validated with FILTER_VALIDATE_EMAIL")
    : testFail("Email validated with FILTER_VALIDATE_EMAIL");

(strpos($source, "\$newName === ''") !== false || strpos($source, 'trim') !== false)
    ? testOk("Name empty/trim check exists")
    : testFail("Name empty/trim check exists");

// ──────────────────────────────────────────────────────────────────────────
// TEST 9: Experiences query uses user_id from session
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 9: Experiences Fetched by Session user_id ────────────────────\n";
strpos($source, 'FROM experiences') !== false && strpos($source, 'WHERE user_id = ?') !== false
    ? testOk("Experiences queried with 'WHERE user_id = ?' prepared statement")
    : testFail("Experiences queried with 'WHERE user_id = ?' prepared statement");

// ──────────────────────────────────────────────────────────────────────────
// TEST 10: No-experience state message
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 10: Empty Experience State ───────────────────────────────────\n";
strpos($source, 'No experiences shared yet') !== false
    ? testOk("Has 'No experiences shared yet.' empty state message")
    : testFail("Has 'No experiences shared yet.' empty state message");

// ──────────────────────────────────────────────────────────────────────────
// TEST 11: Explore Experiences link points to experiences.php
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 11: Explore Experiences Link ─────────────────────────────────\n";
strpos($source, 'href="experiences.php"') !== false
    ? testOk("Links to experiences.php (Explore Experiences)")
    : testFail("Links to experiences.php (Explore Experiences)");

// ──────────────────────────────────────────────────────────────────────────
// TEST 12: Includes header.php and footer.php
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 12: Header & Footer Included ─────────────────────────────────\n";
strpos($source, 'includes/header.php') !== false
    ? testOk("Includes includes/header.php")
    : testFail("Includes includes/header.php");

strpos($source, 'includes/footer.php') !== false
    ? testOk("Includes includes/footer.php")
    : testFail("Includes includes/footer.php");

// ──────────────────────────────────────────────────────────────────────────
// TEST 13: Live DB Query — fetch user 1 (abhishek aman) and his experiences
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 13: DB Query Tests ───────────────────────────────────────────\n";
$userId = 1; // abhishek aman — has 2 experiences in DB

$stmtU = $conn->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
$stmtU->bind_param("i", $userId);
$stmtU->execute();
$resU = $stmtU->get_result();
if ($resU->num_rows === 1) {
    $u = $resU->fetch_assoc();
    testOk("User fetched: {$u['name']} ({$u['email']}, role: {$u['role']})");
} else {
    testFail("User fetch for id=1 returned 0 rows");
}
$stmtU->close();

$stmtE = $conn->prepare("SELECT id, company, role FROM experiences WHERE user_id = ? ORDER BY id DESC");
$stmtE->bind_param("i", $userId);
$stmtE->execute();
$resE = $stmtE->get_result();
$expCount = $resE->num_rows;
$expCount === 2
    ? testOk("Experiences for user_id=1: $expCount (expected 2)")
    : testFail("Experiences for user_id=1: $expCount (expected 2)");
$stmtE->close();

// User 7 (Student One) — should have 0 experiences
$userId7 = 7;
$stmtE7 = $conn->prepare("SELECT id FROM experiences WHERE user_id = ?");
$stmtE7->bind_param("i", $userId7);
$stmtE7->execute();
$stmtE7->store_result();
$stmtE7->num_rows === 0
    ? testOk("User 7 has 0 experiences — no-experience state will trigger")
    : testFail("User 7 has 0 experiences (expected 0, got {$stmtE7->num_rows})");
$stmtE7->close();

// ──────────────────────────────────────────────────────────────────────────
// TEST 14: Role isolation test — UPDATE must target only session user
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 14: Role Cannot Be Changed (Source Audit) ─────────────────────\n";
// Check that no $_POST['role'] is being passed into any UPDATE
$hasBadRolePost = preg_match('/\$_POST\s*\[\s*[\'"]role[\'"]\s*\]/', $source);
$hasBadRolePost
    ? testFail("No \$_POST['role'] captured in profile update")
    : testOk("No \$_POST['role'] captured — role is not editable");

// ──────────────────────────────────────────────────────────────────────────
// TEST 15: HTTP redirect check (profile.php without session → 302 to login)
// ──────────────────────────────────────────────────────────────────────────
echo "── Test 15: HTTP Redirect Check ──────────────────────────────────────\n";
$headers = get_headers("http://localhost/placement-portal/profile.php", 0);
if ($headers) {
    $statusLine = $headers[0] ?? '';
    $locationLine = '';
    foreach ($headers as $h) {
        if (stripos($h, 'Location:') === 0) {
            $locationLine = $h;
            break;
        }
    }
    $isRedirect = strpos($statusLine, '302') !== false;
    $isRedirect
        ? testOk("HTTP 302 redirect issued: $statusLine")
        : testFail("Expected HTTP 302", "Got: $statusLine");

    strpos($locationLine, 'login.php') !== false
        ? testOk("Redirects to login.php: $locationLine")
        : testFail("Redirects to login.php", "Location: $locationLine");
} else {
    testFail("Could not fetch HTTP headers — Apache may not be running");
}

$conn->close();

// ──────────────────────────────────────────────────────────────────────────
echo "\n=== Results: $passed passed, $failed failed ===\n";
?>
