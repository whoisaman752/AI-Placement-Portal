<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== CLEANING UP TEMPORARY TEST DATA ===\n";

// Delete test records created by test runners (user_id = 101, 102, or test files)
$conn->query("DELETE FROM resume_suggestions WHERE user_id IN (101, 102) OR original_text LIKE '%Made a placement portal%'");
$conn->query("DELETE FROM enhanced_resumes WHERE user_id IN (101, 102) OR file_path LIKE '%e2e_enhanced_test%'");
$conn->query("DELETE FROM ats_analysis WHERE user_id IN (101, 102) OR jd_id IN (SELECT id FROM job_descriptions WHERE title = 'Full Stack PHP/React Developer')");
$conn->query("DELETE FROM job_descriptions WHERE title = 'Full Stack PHP/React Developer' OR user_id IN (101, 102)");
$conn->query("DELETE FROM resumes WHERE user_id IN (101, 102) OR file_name = 'e2e_test_resume.pdf'");
$conn->query("DELETE FROM users WHERE id IN (101, 102)");

echo "Database test rows cleaned up.\n";

// Remove temporary test files
$temp_files = [
    __DIR__ . '/test_reportlab_ats.pdf',
    __DIR__ . '/test_enhanced_output.pdf',
    __DIR__ . '/../uploads/enhanced_cvs/e2e_enhanced_test.pdf'
];

foreach ($temp_files as $f) {
    if (file_exists($f)) {
        unlink($f);
        echo "Removed temporary test file: " . basename($f) . "\n";
    }
}

echo "Cleanup completed successfully!\n";
$conn->close();
?>
