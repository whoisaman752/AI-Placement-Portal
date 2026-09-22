<?php
require_once __DIR__ . '/../backend/config.php';
require_once __DIR__ . '/../backend/cv/cv_helpers.php';

$r = $conn->query("SELECT file_path, file_name FROM resumes WHERE id=910");
$row = $r->fetch_assoc();
$abs = __DIR__ . '/../' . ltrim($row['file_path'], '/\\');
echo "path=$abs exists=" . (file_exists($abs)?'yes':'no') . "\n";
$text = cv_enhancer_reextract_text($abs, $row['file_name']);
echo "len=" . strlen($text) . "\n";
echo substr($text, 0, 800) . "\n\n---\n";
$ch = curl_init('http://127.0.0.1:5000/structure-resume');
curl_setopt_array($ch,[CURLOPT_POST=>1,CURLOPT_POSTFIELDS=>json_encode(['resume_text'=>$text]),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>1]);
$sr = json_decode(curl_exec($ch),true)['structured_resume']??[];
curl_close($ch);
echo 'name=' . ($sr['personal']['name']??'') . ' exp=' . count($sr['experience']??[]) . ' proj=' . count($sr['projects']??[]) . "\n";
$conn->close();
