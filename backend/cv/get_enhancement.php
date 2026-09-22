<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Get recent resumes — newest first, server-side formatted date
$resumes = [];
$stmt = $conn->prepare(
    "SELECT id, file_name,
            DATE_FORMAT(created_at, '%d %b %Y') as created_at,
            created_at as created_at_raw
     FROM resumes
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 50"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$r_res = $stmt->get_result();
while ($row = $r_res->fetch_assoc()) {
    $resumes[] = $row;
}
$stmt->close();

// Get recent ATS analyses — newest first with JD title and formatted score
$analyses = [];
$stmt = $conn->prepare(
    "SELECT a.id, a.resume_id, ROUND(a.ats_score, 2) as ats_score,
            DATE_FORMAT(a.created_at, '%d %b %Y') as created_at,
            a.created_at as created_at_raw,
            COALESCE(NULLIF(TRIM(j.title), ''), 'Untitled Role') as jd_title
     FROM ats_analysis a
     LEFT JOIN job_descriptions j ON a.jd_id = j.id
     WHERE a.user_id = ?
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 50"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$a_res = $stmt->get_result();
while ($row = $a_res->fetch_assoc()) {
    $analyses[] = $row;
}
$stmt->close();

// Get recent enhanced resumes
$enhanced_cvs = [];
$stmt = $conn->prepare(
    "SELECT id, source_resume_id, analysis_id, file_path,
            before_ats_score, after_ats_score,
            DATE_FORMAT(created_at, '%d %b %Y') as created_at
     FROM enhanced_resumes
     WHERE user_id = ?
     ORDER BY id DESC
     LIMIT 5"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$e_res = $stmt->get_result();
while ($row = $e_res->fetch_assoc()) {
    $enhanced_cvs[] = $row;
}
$stmt->close();

$conn->close();

echo json_encode([
    'success'      => true,
    'resumes'      => $resumes,
    'analyses'     => $analyses,
    'enhanced_cvs' => $enhanced_cvs
]);
?>
