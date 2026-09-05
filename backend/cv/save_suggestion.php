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
$data = json_decode($raw_input, true) ?? $_POST;

$suggestion_id = (int)($data['suggestion_id'] ?? 0);
$action        = trim($data['action'] ?? '');
$edited_text   = trim($data['edited_text'] ?? '');

if ($suggestion_id <= 0 || !in_array($action, ['accept', 'reject', 'edit'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input parameters']);
    exit();
}

// Security Check: ownership check
$stmt = $conn->prepare("SELECT id, evidence_status FROM resume_suggestions WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $suggestion_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Suggestion not found or access denied']);
    exit();
}

$sug = $res->fetch_assoc();
$stmt->close();

// Anti-Fabrication Rule: UNSUPPORTED suggestions cannot be accepted
if ($action === 'accept' && $sug['evidence_status'] === 'UNSUPPORTED') {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Anti-Fabrication Rule: Cannot accept unsupported suggestions lacking resume evidence.']);
    exit();
}

if ($action === 'accept') {
    $stmt = $conn->prepare("UPDATE resume_suggestions SET status = 'accepted' WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $suggestion_id, $user_id);
    $new_status = 'accepted';
} elseif ($action === 'reject') {
    $stmt = $conn->prepare("UPDATE resume_suggestions SET status = 'rejected' WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $suggestion_id, $user_id);
    $new_status = 'rejected';
} elseif ($action === 'edit') {
    if (empty($edited_text)) {
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'Edited text cannot be empty']);
        exit();
    }
    $stmt = $conn->prepare("UPDATE resume_suggestions SET suggested_text = ?, status = 'edited' WHERE id = ? AND user_id = ?");
    $stmt->bind_param("sii", $edited_text, $suggestion_id, $user_id);
    $new_status = 'edited';
}

if ($stmt->execute()) {
    $stmt->close();
    $conn->close();
    echo json_encode([
        'success' => true,
        'message' => "Suggestion updated to {$new_status}",
        'suggestion_id' => $suggestion_id,
        'status' => $new_status,
        'suggested_text' => ($action === 'edit') ? $edited_text : null
    ]);
} else {
    $error = $stmt->error;
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Database update failed: ' . $error]);
}
?>
