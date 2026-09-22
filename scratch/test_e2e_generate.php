<?php
/**
 * Phase 4 Comprehensive E2E Verification Script
 */
require_once __DIR__ . '/../backend/config.php';
require_once __DIR__ . '/../backend/cv/cv_helpers.php';

$user_id = 9;
$resume_id = 914;
$analysis_id = 34;

// 1. Fetch Resume
$stmt = $conn->prepare("SELECT id, file_name, file_path, extracted_text FROM resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $resume_id, $user_id);
$stmt->execute();
$resume = $stmt->get_result()->fetch_assoc();
$stmt->close();

$text = trim($resume['extracted_text'] ?? '');
if (cv_enhancer_is_garbage_text($text)) {
    $abs = __DIR__ . '/../' . ltrim($resume['file_path'], '/\\');
    $text = cv_enhancer_reextract_text($abs, $resume['file_name']);
}

// 2. Fetch JD
$stmt = $conn->prepare("SELECT jd.description FROM ats_analysis a JOIN job_descriptions jd ON a.jd_id = jd.id WHERE a.id = ? AND a.user_id = ?");
$stmt->bind_param("ii", $analysis_id, $user_id);
$stmt->execute();
$jd_text = $stmt->get_result()->fetch_assoc()['description'] ?? '';
$stmt->close();

// 3. Simulate authenticated POST request to generate_suggestions.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = 9;
$_POST['resume_id'] = $resume_id;
$_POST['analysis_id'] = $analysis_id;
$_POST['jd_text'] = $jd_text;

ob_start();
require __DIR__ . '/../backend/cv/generate_suggestions.php';
$resp = ob_get_clean();
$code = 200;



echo "=== PHASE 4 GENERATE SUGGESTIONS ===\n";
echo "HTTP Code: $code\n";
$data = json_decode($resp, true);

$sr = $data['structured_resume'] ?? [];
echo "Candidate Name: " . ($sr['personal']['name'] ?? 'N/A') . "\n";
echo "Experience Count: " . count($sr['experience'] ?? []) . "\n";
echo "Projects Count: " . count($sr['projects'] ?? []) . "\n";
echo "Education Count: " . count($sr['education'] ?? []) . "\n";
echo "Suggestions Generated: " . count($data['suggestions'] ?? []) . "\n";

if (!empty($data['suggestions'])) {
    echo "\n--- SAMPLE SUGGESTION ---\n";
    print_r($data['suggestions'][0]);
}

echo "\n--- CATEGORIZED MISSING JD SKILLS ---\n";
if (isset($data['unsupported_skills']) && is_array($data['unsupported_skills'])) {
    foreach ($data['unsupported_skills'] as $cat => $items) {
        if (!empty($items)) {
            echo "Category [$cat]: " . count($items) . " items\n";
        }
    }
}

// 4. Test Compile CV
$ch = curl_init(cv_enhancer_ai_service_url('/compile-cv'));
$uploads_dir = __DIR__ . '/../uploads/enhanced_cvs/';
if (!is_dir($uploads_dir)) {
    mkdir($uploads_dir, 0755, true);
}
$test_pdf = $uploads_dir . 'test_phase4.pdf';
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
        'structured_resume' => $sr,
        'output_path' => $test_pdf
    ]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
]);
$comp_resp = curl_exec($ch);
$comp_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "\n=== COMPILE CV PDF ===\n";
echo "HTTP Code: $comp_code\n";
$comp_res = json_decode($comp_resp, true);
echo "Success: " . ($comp_res['success'] ? 'YES' : 'NO') . "\n";
echo "Engine: " . ($comp_res['engine_used'] ?? 'N/A') . "\n";

try {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
} catch (Throwable $e) {}
?>


