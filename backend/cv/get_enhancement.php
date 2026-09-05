<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Get recent resumes
$resumes = [];
$stmt = $conn->prepare("SELECT id, file_name, uploaded_at FROM resumes WHERE user_id = ? ORDER BY id DESC LIMIT 10");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$r_res = $stmt->get_result();
while ($row = $r_res->fetch_assoc()) {
    $resumes[] = $row;
}
$stmt->close();

// Get recent ATS analyses
$analyses = [];
$stmt = $conn->prepare("SELECT a.id, a.resume_id, a.ats_score, a.created_at, j.title as jd_title FROM ats_analysis a LEFT JOIN job_descriptions j ON a.jd_id = j.id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 10");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$a_res = $stmt->get_result();
while ($row = $a_res->fetch_assoc()) {
    $analyses[] = $row;
}
$stmt->close();

// Get recent enhanced resumes
$enhanced_cvs = [];
$stmt = $conn->prepare("SELECT id, source_resume_id, analysis_id, file_path, before_ats_score, after_ats_score, created_at FROM enhanced_resumes WHERE user_id = ? ORDER BY id DESC LIMIT 5");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$e_res = $stmt->get_result();
while ($row = $e_res->fetch_assoc()) {
    $enhanced_cvs[] = $row;
}
$stmt->close();

$conn->close();

echo json_encode([
    'success' => true,
    'resumes' => $resumes,
    'analyses' => $analyses,
    'enhanced_cvs' => $enhanced_cvs
]);
?>
