<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';

// 1. Enforce Authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login to view ATS analysis.']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$analysis_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($analysis_id > 0) {
    // Fetch specific analysis record with strict user isolation check
    $stmt = $conn->prepare("SELECT a.*, r.file_name, r.file_path, j.title AS jd_title, j.description AS jd_description 
                            FROM ats_analysis a 
                            JOIN resumes r ON a.resume_id = r.id 
                            LEFT JOIN job_descriptions j ON a.jd_id = j.id 
                            WHERE a.id = ? AND a.user_id = ?");
    $stmt->bind_param("ii", $analysis_id, $user_id);
} else {
    // Fetch latest analysis record for current user
    $stmt = $conn->prepare("SELECT a.*, r.file_name, r.file_path, j.title AS jd_title, j.description AS jd_description 
                            FROM ats_analysis a 
                            JOIN resumes r ON a.resume_id = r.id 
                            LEFT JOIN job_descriptions j ON a.jd_id = j.id 
                            WHERE a.user_id = ? 
                            ORDER BY a.created_at DESC LIMIT 1");
    $stmt->bind_param("i", $user_id);
}

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'No analysis history found.']);
    exit();
}

$row = $result->fetch_assoc();
$stmt->close();
$conn->close();

echo json_encode([
    'success' => true,
    'data' => [
        'id' => (int)$row['id'],
        'resume_id' => (int)$row['resume_id'],
        'jd_id' => (int)$row['jd_id'],
        'file_name' => htmlspecialchars($row['file_name']),
        'jd_title' => htmlspecialchars($row['jd_title'] ?? 'Target Position'),
        'ats_score' => (float)$row['ats_score'],
        'skill_match_score' => (float)$row['skill_match_score'],
        'keyword_match_score' => (float)$row['keyword_match_score'],
        'jd_similarity_score' => (float)$row['jd_similarity_score'],
        'structure_score' => (float)$row['structure_score'],
        'matched_skills' => json_decode($row['matched_skills'], true) ?? [],
        'missing_skills' => json_decode($row['missing_skills'], true) ?? [],
        'matched_keywords' => json_decode($row['matched_keywords'], true) ?? [],
        'missing_keywords' => json_decode($row['missing_keywords'], true) ?? [],
        'suggestions' => json_decode($row['suggestions'], true) ?? [],
        'created_at' => $row['created_at']
    ]
]);
?>
