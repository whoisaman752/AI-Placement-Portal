<?php
require_once __DIR__ . '/../backend/config.php';

echo "=== MIGRATING PHASE 4 TABLES ===\n";

$sql = file_get_contents(__DIR__ . '/../database/migrations/001_create_cv_enhancer_tables.sql');

if ($conn->multi_query($sql)) {
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
    } while ($conn->more_results() && $conn->next_result());
    echo "Migration completed successfully!\n";
} else {
    echo "Migration error: " . $conn->error . "\n";
}

// Verify tables exist
$res = $conn->query("SHOW TABLES LIKE 'enhanced_resumes'");
echo "enhanced_resumes table exists: " . ($res->num_rows > 0 ? "YES" : "NO") . "\n";

$res = $conn->query("SHOW TABLES LIKE 'resume_suggestions'");
echo "resume_suggestions table exists: " . ($res->num_rows > 0 ? "YES" : "NO") . "\n";

$conn->close();
?>
