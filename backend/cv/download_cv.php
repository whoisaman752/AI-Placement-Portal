<?php
session_start();

require_once '../config.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die("Unauthorized");
}

$user_id = (int)$_SESSION['user_id'];
$enhanced_id = (int)($_GET['id'] ?? 0);

if ($enhanced_id <= 0) {
    http_response_code(400);
    die("Invalid request");
}

$stmt = $conn->prepare("SELECT file_path FROM enhanced_resumes WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $enhanced_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    $stmt->close();
    $conn->close();
    http_response_code(403);
    die("Access denied or file not found.");
}

$row = $res->fetch_assoc();
$stmt->close();
$conn->close();

$rel_path = $row['file_path'];
$abs_path = __DIR__ . '/../../' . $rel_path;

if (!file_exists($abs_path)) {
    http_response_code(404);
    die("PDF file not found on server storage.");
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="Enhanced_CV_' . $_SESSION['name'] . '.pdf"');
header('Content-Length: ' . filesize($abs_path));
readfile($abs_path);
exit();
?>
