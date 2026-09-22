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
$data = json_decode($raw_input, true) ?? $_POST;

$resume_id = (int)($data['resume_id'] ?? 0);
$analysis_id = (int)($data['analysis_id'] ?? 0);
$jd_text = trim($data['jd_text'] ?? '');
$structured_resume = $data['structured_resume'] ?? null;

if ($resume_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Resume ID']);
    exit();
}

// Check resume ownership & get extracted_text
$stmt = $conn->prepare("SELECT id, file_name, file_path, extracted_text FROM resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $resume_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Resume not found or access denied']);
    exit();
}
$resume = $res->fetch_assoc();
$stmt->close();

$raw_text = trim($resume['extracted_text'] ?? '');

if (cv_enhancer_is_garbage_text($raw_text)) {
    $abs_path = __DIR__ . '/../../' . ltrim($resume['file_path'], '/\\');
    $reextracted = cv_enhancer_reextract_text($abs_path, $resume['file_name']);
    if (!empty($reextracted)) {
        $raw_text = $reextracted;
        $upd = $conn->prepare("UPDATE resumes SET extracted_text = ? WHERE id = ? AND user_id = ?");
        $upd->bind_param("sii", $raw_text, $resume_id, $user_id);
        $upd->execute();
        $upd->close();
    }
}

// Fetch JD text if missing
if (empty($jd_text) && $analysis_id > 0) {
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
    echo json_encode(['success' => false, 'message' => 'Job Description is required for ATS re-analysis']);
    exit();
}

// Get structured resume from Python if not supplied
if (!$structured_resume || (empty($structured_resume['experience']) && empty($structured_resume['projects']))) {
    $ch = curl_init(cv_enhancer_ai_service_url('/structure-resume'));
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['resume_text' => $raw_text]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $str_res = curl_exec($ch);
    curl_close($ch);

    $str_json = json_decode($str_res, true);
    $structured_resume = $str_json['structured_resume'] ?? [];
}

// Fetch accepted / edited suggestions from DB
$sug_stmt = $conn->prepare("SELECT section, original_text, suggested_text, status FROM resume_suggestions WHERE user_id = ? AND status IN ('accepted', 'edited') AND (analysis_id = ? OR (? = 0 AND analysis_id IS NULL))");
$sug_stmt->bind_param("iii", $user_id, $analysis_id, $analysis_id);
$sug_stmt->execute();
$sug_res = $sug_stmt->get_result();

$applied_suggestions = [];
while ($row = $sug_res->fetch_assoc()) {
    $applied_suggestions[] = $row;
}
$sug_stmt->close();

// Apply accepted / edited wording to structured resume
foreach ($applied_suggestions as $s) {
    $sec = $s['section'];
    $orig = trim($s['original_text']);
    $sug  = trim($s['suggested_text']);

    if (isset($structured_resume[$sec]) && is_array($structured_resume[$sec])) {
        for ($i = 0; $i < count($structured_resume[$sec]); $i++) {
            if (isset($structured_resume[$sec][$i]['bullets']) && is_array($structured_resume[$sec][$i]['bullets'])) {
                for ($b = 0; $b < count($structured_resume[$sec][$i]['bullets']); $b++) {
                    if (trim($structured_resume[$sec][$i]['bullets'][$b]) === $orig) {
                        $structured_resume[$sec][$i]['bullets'][$b] = $sug;
                    }
                }
            }
        }
    }
}

// Prepare output PDF path
$uploads_dir = __DIR__ . '/../../uploads/enhanced_cvs/';
if (!is_dir($uploads_dir)) {
    mkdir($uploads_dir, 0755, true);
}

$rand_name = 'enhanced_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
$abs_pdf_path = $uploads_dir . $rand_name;
$rel_pdf_path = 'uploads/enhanced_cvs/' . $rand_name;

// 1. Call Python Service to Compile PDF
$ch = curl_init(cv_enhancer_ai_service_url('/compile-cv'));
$payload = json_encode([
    'structured_resume' => $structured_resume,
    'output_path' => $abs_pdf_path
]);

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$comp_response = curl_exec($ch);
$comp_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$comp_res = json_decode($comp_response, true);
if ($comp_code !== 200 || !($comp_res['success'] ?? false) || !file_exists($abs_pdf_path)) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'PDF compilation failed: ' . ($comp_res['error'] ?? 'Unknown error')]);
    exit();
}

$engine_used = $comp_res['engine_used'] ?? 'Python PDF Engine';
$latex_content = $comp_res['tex_content'] ?? '';

// 2. Fetch Before ATS score
$before_ats_score = 0.0;
$before_ats_json = [];
if ($analysis_id > 0) {
    $stmt = $conn->prepare("SELECT ats_score, skill_match_score, keyword_match_score, jd_similarity_score, structure_score, COALESCE(experience_score, 0.00) as experience_score FROM ats_analysis WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $analysis_id, $user_id);
    $stmt->execute();
    $b_res = $stmt->get_result();
    if ($b_row = $b_res->fetch_assoc()) {
        $before_ats_score = (float)$b_row['ats_score'];
        $before_ats_json = $b_row;
    }
    $stmt->close();
}

// 3. Call Python Service to Re-analyze Enhanced PDF using EXACT Phase 3 ATS Analyzer
$ch = curl_init(cv_enhancer_ai_service_url('/reanalyze-cv'));
$re_payload = json_encode([
    'pdf_path' => $abs_pdf_path,
    'jd_text'  => $jd_text
]);

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $re_payload);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);

$re_response = curl_exec($ch);
curl_close($ch);

$re_res = json_decode($re_response, true);
$after_ats = $re_res['after_ats'] ?? [];
$after_ats_score = (float)($after_ats['ats_score'] ?? 0.0);

// Calculate score diff
$score_delta = round($after_ats_score - $before_ats_score, 2);

// 4. Save Record into enhanced_resumes DB table
$enhanced_json = json_encode($structured_resume);
$after_ats_json_str = json_encode($after_ats);

$ins_stmt = $conn->prepare("INSERT INTO enhanced_resumes (user_id, source_resume_id, analysis_id, enhanced_content, latex_content, file_path, before_ats_score, after_ats_score, ats_reanalysis_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$ins_stmt->bind_param("iiisssdds", $user_id, $resume_id, $analysis_id, $enhanced_json, $latex_content, $rel_pdf_path, $before_ats_score, $after_ats_score, $after_ats_json_str);

if ($ins_stmt->execute()) {
    $enhanced_id = $ins_stmt->insert_id;
    $ins_stmt->close();
    $conn->close();

    echo json_encode([
        'success' => true,
        'enhanced_id' => $enhanced_id,
        'engine_used' => $engine_used,
        'file_path' => $rel_pdf_path,
        'before_ats_score' => $before_ats_score,
        'after_ats_score' => $after_ats_score,
        'score_delta' => $score_delta,
        'before_ats' => $before_ats_json,
        'after_ats' => $after_ats,
        'structured_resume' => $structured_resume
    ]);
} else {
    $error = $ins_stmt->error;
    $ins_stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Database save failed: ' . $error]);
}
?>
