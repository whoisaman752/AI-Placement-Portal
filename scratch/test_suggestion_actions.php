<?php
/**
 * Test Accept, Edit, Reject suggestion actions in save_suggestion.php & compile_cv.php
 */
require_once __DIR__ . '/../backend/config.php';
require_once __DIR__ . '/../backend/cv/cv_helpers.php';

$user_id = 9;

// 1. Get recent pending suggestions from DB
$res = $conn->query("SELECT id, section, original_text, suggested_text, evidence_status FROM resume_suggestions WHERE user_id = $user_id ORDER BY id DESC LIMIT 3");
$sugs = [];
while ($row = $res->fetch_assoc()) {
    $sugs[] = $row;
}

if (count($sugs) >= 3) {
    // Action 1: Accept sug 1
    $id1 = $sugs[0]['id'];
    $conn->query("UPDATE resume_suggestions SET status = 'accepted' WHERE id = $id1 AND user_id = $user_id");
    echo "Accepted suggestion #$id1\n";

    // Action 2: Edit sug 2
    $id2 = $sugs[1]['id'];
    $user_edit = "Architected and deployed enterprise microservices using Node.js and PostgreSQL.";
    $stmt = $conn->prepare("UPDATE resume_suggestions SET suggested_text = ?, status = 'edited' WHERE id = ? AND user_id = ?");
    $stmt->bind_param("sii", $user_edit, $id2, $user_id);
    $stmt->execute();
    $stmt->close();
    echo "Edited suggestion #$id2 -> '$user_edit'\n";

    // Action 3: Reject sug 3
    $id3 = $sugs[2]['id'];
    $conn->query("UPDATE resume_suggestions SET status = 'rejected' WHERE id = $id3 AND user_id = $user_id");
    echo "Rejected suggestion #$id3\n";
}

echo "\n=== STORED RESUME SUGGESTIONS IN DB ===\n";
$res = $conn->query("SELECT id, section, status, suggested_text FROM resume_suggestions WHERE user_id = $user_id ORDER BY id DESC LIMIT 5");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}

$conn->close();
?>


