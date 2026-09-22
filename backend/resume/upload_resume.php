<?php
session_start();
header('Content-Type: application/json');

require_once '../config.php';

// 1. Enforce Authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login to upload your resume.']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// 2. Validate File Upload Presence
if (!isset($_FILES['resume_file']) || $_FILES['resume_file']['error'] !== UPLOAD_ERR_OK) {
    $error_msg = 'No resume file uploaded or upload error occurred.';
    if (isset($_FILES['resume_file']['error'])) {
        switch ($_FILES['resume_file']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error_msg = 'Uploaded file exceeds the maximum allowed size (10MB).';
                break;
            case UPLOAD_ERR_NO_FILE:
                $error_msg = 'Please select a PDF or DOCX file to upload.';
                break;
        }
    }
    echo json_encode(['success' => false, 'message' => $error_msg]);
    exit();
}

$file = $_FILES['resume_file'];
$original_name = basename($file['name']);
$file_size = $file['size'];
$tmp_path = $file['tmp_name'];

// 3. Validation: Size limit (10 MB)
if ($file_size > 10 * 1024 * 1024) {
    echo json_encode(['success' => false, 'message' => 'File size exceeds maximum 10MB limit.']);
    exit();
}

// 4. Validation: File extension & MIME type
$allowed_extensions = ['pdf', 'docx'];
$ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

if (!in_array($ext, $allowed_extensions)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file format. Only PDF and DOCX files are allowed.']);
    exit();
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime_type = finfo_file($finfo, $tmp_path);
finfo_close($finfo);

$allowed_mimes = [
    'application/pdf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/msword',
    'application/x-pdf',
    'application/octet-stream'
];

if (!in_array($mime_type, $allowed_mimes)) {
    echo json_encode(['success' => false, 'message' => 'Security error: Invalid file MIME type detected.']);
    exit();
}

// 5. Generate Secure Randomized Storage Filename
$target_dir = __DIR__ . '/../../uploads/resumes/';
if (!is_dir($target_dir)) {
    mkdir($target_dir, 0755, true);
}

$random_bytes = bin2hex(random_bytes(16));
$stored_filename = $random_bytes . '.' . $ext;
$target_path = $target_dir . $stored_filename;
$relative_path = 'uploads/resumes/' . $stored_filename;

if (!move_uploaded_file($tmp_path, $target_path)) {
    echo json_encode(['success' => false, 'message' => 'Failed to save uploaded file to server storage.']);
    exit();
}

// 6. Extract Text via Python AI Service (or Fallback Reader)
$extracted_text = '';

// Call Python Service at http://127.0.0.1:5000/extract
$ch = curl_init('http://127.0.0.1:5000/extract');
$cfile = new CURLFile($target_path, $mime_type, $original_name);
$data = ['file' => $cfile];

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code === 200 && $response) {
    $res_data = json_decode($response, true);
    if (isset($res_data['extracted_text'])) {
        $extracted_text = $res_data['extracted_text'];
    }
}

// Basic PHP text extraction fallback if python service unavailable
if (empty($extracted_text)) {
    if ($ext === 'pdf') {
        $raw = file_get_contents($target_path);
        preg_match_all('/BT\s*(.*?)\s*ET/s', $raw, $matches);
        $lines = [];
        foreach ($matches[1] as $block) {
            preg_match_all('/\((.*?)\)\s*T[jJ]/', $block, $txts);
            if (!empty($txts[1])) {
                $lines[] = implode(' ', $txts[1]);
            }
        }
        $extracted_text = trim(implode("\n", $lines));
        if (empty($extracted_text)) {
            $extracted_text = preg_replace('/[^a-zA-Z0-9\s\.,@\-\+]/', ' ', $raw);
            $extracted_text = preg_replace('/\s+/', ' ', $extracted_text);
        }
    } elseif ($ext === 'docx') {
        $zip = new ZipArchive();
        if ($zip->open($target_path) === true) {
            if (($index = $zip->locateName('word/document.xml')) !== false) {
                $xml_data = $zip->getFromIndex($index);
                $paragraphs = [];
                if (preg_match_all('/<w:p[\s>][\s\S]*?<\/w:p>/', $xml_data, $para_matches)) {
                    foreach ($para_matches[0] as $para_xml) {
                        $text = preg_replace('/<[^>]+>/', '', $para_xml);
                        $text = html_entity_decode(trim($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        if ($text !== '') {
                            $paragraphs[] = $text;
                        }
                    }
                }
                $extracted_text = !empty($paragraphs) ? implode("\n", $paragraphs) : strip_tags($xml_data);
            }
            $zip->close();
        }
    }
}

// Retry extraction via Python when fallback output is low quality
if (!empty($target_path) && (empty($extracted_text) || preg_match('/^(PDF-|%%PDF)/i', substr($extracted_text, 0, 20)))) {
    $ch = curl_init('http://127.0.0.1:5000/extract');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['file_path' => str_replace('\\', '/', $target_path)]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 20,
    ]);
    $retry_response = curl_exec($ch);
    $retry_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($retry_code === 200 && $retry_response) {
        $retry_data = json_decode($retry_response, true);
        if (!empty($retry_data['extracted_text'])) {
            $extracted_text = $retry_data['extracted_text'];
        }
    }
}

$extracted_text = trim($extracted_text);

// 7. Store Resume in Database using Prepared Statement
$stmt = $conn->prepare("INSERT INTO resumes (user_id, file_name, file_path, extracted_text) VALUES (?, ?, ?, ?)");
$stmt->bind_param("isss", $user_id, $original_name, $relative_path, $extracted_text);

if ($stmt->execute()) {
    $resume_id = $stmt->insert_id;
    $stmt->close();
    $conn->close();

    echo json_encode([
        'success' => true,
        'message' => 'Resume uploaded successfully.',
        'resume_id' => $resume_id,
        'file_name' => htmlspecialchars($original_name),
        'extracted_text' => $extracted_text,
        'char_count' => strlen($extracted_text)
    ]);
} else {
    $error = $stmt->error;
    $stmt->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Database insert error: ' . $error]);
}
?>
