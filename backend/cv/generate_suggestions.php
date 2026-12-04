<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/cv_helpers.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$raw_input = file_get_contents('php://input');
$json_input = json_decode($raw_input, true) ?? [];

$resume_id   = (int)($_POST['resume_id']   ?? $json_input['resume_id']   ?? 0);
$analysis_id = (int)($_POST['analysis_id'] ?? $json_input['analysis_id'] ?? 0);
$jd_text     = trim($_POST['jd_text']      ?? $json_input['jd_text']     ?? '');

cv_enhancer_debug_log('generate_suggestions.php:entry', 'Request received', [
    'user_id' => $user_id,
    'resume_id' => $resume_id,
    'analysis_id' => $analysis_id,
    'jd_len' => strlen($jd_text),
    'payload_keys' => array_keys($json_input)
], 'A');

if ($resume_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing Resume ID.']);
    exit();
}

// Security Check: Resume ownership
$stmt = $conn->prepare("SELECT id, file_name, file_path, extracted_text FROM resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $resume_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Resume not found or access denied.']);
    exit();
}

$resume = $res->fetch_assoc();
$stmt->close();

$extracted_text = trim($resume['extracted_text'] ?? '');

// Re-extract via Python when stored text is garbage (common for PDFs uploaded while AI service was down)
if (cv_enhancer_is_garbage_text($extracted_text)) {
    $abs_path = __DIR__ . '/../../' . ltrim($resume['file_path'], '/\\');
    $reextracted = cv_enhancer_reextract_text($abs_path, $resume['file_name']);
    if (!empty($reextracted)) {
        $extracted_text = $reextracted;
        $upd = $conn->prepare("UPDATE resumes SET extracted_text = ? WHERE id = ? AND user_id = ?");
        $upd->bind_param("sii", $extracted_text, $resume_id, $user_id);
        $upd->execute();
        $upd->close();
    }
}

if (empty($extracted_text)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Resume contains no extractable text. Please re-upload your resume.']);
    exit();
}

// Fetch JD text if analysis_id provided and jd_text not supplied directly
if ($analysis_id > 0 && empty($jd_text)) {
    $stmt = $conn->prepare("SELECT jd.description FROM ats_analysis a JOIN job_descriptions jd ON a.jd_id = jd.id WHERE a.id = ? AND a.user_id = ?");
    $stmt->bind_param("ii", $analysis_id, $user_id);
    $stmt->execute();
    $jd_res = $stmt->get_result();
    if ($jd_row = $jd_res->fetch_assoc()) {
        $jd_text = $jd_row['description'];
    }
    $stmt->close();
}

if (empty($jd_text)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Target Job Description is required for CV enhancement.']);
    exit();
}

// --- Call Python AI Service ---
$ai_service_url = cv_enhancer_ai_service_url('/generate-suggestions');
$payload = json_encode([
    'resume_text' => $extracted_text,
    'jd_text'     => $jd_text
]);

cv_enhancer_debug_log('generate_suggestions.php:ai_call', 'Calling AI service', [
    'url' => $ai_service_url,
    'resume_id' => $resume_id,
    'text_len' => strlen($extracted_text)
], 'A');

$ch = curl_init($ai_service_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

// Retry once after ensuring service is up if connection dropped
if (($curl_error || $http_code !== 200) && ($http_code === 0 || $curl_error)) {
    cv_enhancer_ensure_ai_service_running();
    $ch = curl_init($ai_service_url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
}

cv_enhancer_debug_log('generate_suggestions.php:ai_response', 'AI service response', [
    'http_code' => $http_code,
    'curl_error' => $curl_error ?: 'none',
    'response_preview' => substr($response ?: '', 0, 200)
], 'A');

// Server-side logging (never exposed to browser)
if ($curl_error || $http_code !== 200) {
    $log_msg = date('Y-m-d H:i:s') . " [CV Enhancer] AI service error."
        . " URL={$ai_service_url}"
        . " HTTP={$http_code}"
        . " cURL_err=" . ($curl_error ?: 'none')
        . " resume_id={$resume_id} user_id={$user_id}"
        . "\n";
    error_log($log_msg, 3, __DIR__ . '/../../logs/cv_enhancer_errors.log');

    $conn->close();
    if ($http_code === 0 || $curl_error) {
        echo json_encode(['success' => false, 'message' => 'AI enhancement service failed. Please ensure the AI service is running and try again.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'AI enhancement service failed. Please try again.']);
    }
    exit();
}

if (!$response) {
    error_log(date('Y-m-d H:i:s') . " [CV Enhancer] Empty response from AI service. resume_id={$resume_id}\n", 3, __DIR__ . '/../../logs/cv_enhancer_errors.log');
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'AI enhancement service returned an empty response. Please try again.']);
    exit();
}

$ai_res = json_decode($response, true);
if (!is_array($ai_res)) {
    error_log(date('Y-m-d H:i:s') . " [CV Enhancer] Invalid JSON from AI service. Raw response (first 500 chars): " . substr($response, 0, 500) . "\n", 3, __DIR__ . '/../../logs/cv_enhancer_errors.log');
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'AI enhancement service returned malformed data. Please try again.']);
    exit();
}

if (!isset($ai_res['suggestions'])) {
    $err_detail = $ai_res['error'] ?? 'missing suggestions key';
    error_log(date('Y-m-d H:i:s') . " [CV Enhancer] Invalid AI response: {$err_detail}. Keys: " . implode(',', array_keys($ai_res)) . "\n", 3, __DIR__ . '/../../logs/cv_enhancer_errors.log');
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Invalid response from AI suggestion engine. Please try again.']);
    exit();
}

// Save generated suggestions into DB
$suggestions = $ai_res['suggestions'];
$inserted_suggestions = [];

// Create logs directory if it doesn't exist
$logs_dir = __DIR__ . '/../../logs/';
if (!is_dir($logs_dir)) {
    @mkdir($logs_dir, 0755, true);
}

// Clear existing pending suggestions for this user/analysis to avoid duplicates
$del_stmt = $conn->prepare("DELETE FROM resume_suggestions WHERE user_id = ? AND status = 'pending' AND (analysis_id = ? OR (? = 0 AND analysis_id IS NULL))");
$del_stmt->bind_param("iii", $user_id, $analysis_id, $analysis_id);
$del_stmt->execute();
$del_stmt->close();

$ins_stmt = $conn->prepare(
    "INSERT INTO resume_suggestions (user_id, analysis_id, section, original_text, suggested_text, suggestion_type, reason, evidence, evidence_status, confidence, status)
     VALUES (?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
);

foreach ($suggestions as $s) {
    $sec       = $s['section']         ?? 'projects';
    $orig      = $s['original_text']   ?? '';
    $sug       = $s['suggested_text']  ?? '';
    $stype     = $s['suggestion_type'] ?? 'wording';
    $reason    = $s['reason']          ?? '';
    $ev_json   = json_encode($s['evidence'] ?? []);
    $ev_status = $s['evidence_status'] ?? 'SUPPORTED';
    $conf      = (float)($s['confidence'] ?? 1.0);

    $ins_stmt->bind_param(
        "iisssssssd",
        $user_id, $analysis_id, $sec, $orig, $sug,
        $stype, $reason, $ev_json, $ev_status, $conf
    );
    if ($ins_stmt->execute()) {
        $s['id']     = $ins_stmt->insert_id;
        $s['status'] = 'pending';
        $inserted_suggestions[] = $s;
    } else {
        cv_enhancer_debug_log('generate_suggestions.php:db_insert', 'Suggestion insert failed', [
            'error' => $ins_stmt->error,
            'section' => $sec
        ], 'C');
    }
}
$ins_stmt->close();

cv_enhancer_debug_log('generate_suggestions.php:success', 'Suggestions saved', [
    'inserted_count' => count($inserted_suggestions),
    'ai_suggestion_count' => count($suggestions)
], 'C');

$conn->close();

echo json_encode([
    'success'           => true,
    'resume_id'         => $resume_id,
    'analysis_id'       => $analysis_id,
    'structured_resume' => $ai_res['structured_resume']   ?? [],
    'ats_analysis'      => $ai_res['ats_analysis']        ?? [],
    'suggestions'       => $inserted_suggestions,
    'unsupported_skills'=> $ai_res['unsupported_skills']  ?? []
]);
?>
