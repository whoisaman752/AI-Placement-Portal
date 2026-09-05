<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$raw_input = file_get_contents('php://input');
$json_input = json_decode($raw_input, true) ?? [];

$resume_id = (int)($_POST['resume_id'] ?? $json_input['resume_id'] ?? 0);
$analysis_id = (int)($_POST['analysis_id'] ?? $json_input['analysis_id'] ?? 0);
$jd_text   = trim($_POST['jd_text']   ?? $json_input['jd_text']   ?? '');

if ($resume_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing Resume ID.']);
    exit();
}

// Security Check: Resume ownership
$stmt = $conn->prepare("SELECT id, file_name, extracted_text FROM resumes WHERE id = ? AND user_id = ?");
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
if (empty($extracted_text)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Resume contains no extractable text.']);
    exit();
}

// Fetch JD text if analysis_id provided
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

// Call Python AI Service
$ch = curl_init('http://127.0.0.1:5000/generate-suggestions');
$payload = json_encode([
    'resume_text' => $extracted_text,
    'jd_text'     => $jd_text
]);

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 25);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200 || !$response) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'AI Service unavailable or returned an error.']);
    exit();
}

$ai_res = json_decode($response, true);
if (!isset($ai_res['suggestions'])) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Invalid response from AI suggestion engine.']);
    exit();
}

// Save generated suggestions into DB
$suggestions = $ai_res['suggestions'];
$inserted_suggestions = [];

// Clear existing pending suggestions for this analysis/user to avoid clutter
$del_stmt = $conn->prepare("DELETE FROM resume_suggestions WHERE user_id = ? AND status = 'pending' AND (analysis_id = ? OR analysis_id IS NULL)");
$del_stmt->bind_param("ii", $user_id, $analysis_id);
$del_stmt->execute();
$del_stmt->close();

$ins_stmt = $conn->prepare("INSERT INTO resume_suggestions (user_id, analysis_id, section, original_text, suggested_text, suggestion_type, reason, evidence, evidence_status, confidence, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");

foreach ($suggestions as $s) {
    $sec = $s['section'] ?? 'projects';
    $orig = $s['original_text'] ?? '';
    $sug = $s['suggested_text'] ?? '';
    $stype = $s['suggestion_type'] ?? 'wording';
    $reason = $s['reason'] ?? '';
    $ev_json = json_encode($s['evidence'] ?? []);
    $ev_status = $s['evidence_status'] ?? 'SUPPORTED';
    $conf = (float)($s['confidence'] ?? 1.0);

    $ins_stmt->bind_param("iissssssds", $user_id, $analysis_id, $sec, $orig, $sug, $stype, $reason, $ev_json, $ev_status, $conf);
    if ($ins_stmt->execute()) {
        $s['id'] = $ins_stmt->insert_id;
        $inserted_suggestions[] = $s;
    }
}
$ins_stmt->close();
$conn->close();

echo json_encode([
    'success' => true,
    'resume_id' => $resume_id,
    'analysis_id' => $analysis_id,
    'structured_resume' => $ai_res['structured_resume'] ?? [],
    'ats_analysis' => $ai_res['ats_analysis'] ?? [],
    'suggestions' => $inserted_suggestions,
    'unsupported_skills' => $ai_res['unsupported_skills'] ?? []
]);
?>
