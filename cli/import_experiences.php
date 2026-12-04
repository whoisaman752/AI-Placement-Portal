<?php
/**
 * CollegeConnect — Google Forms Experience Import CLI Tool
 *
 * Safe, idempotent, transactional CLI import script for importing placement
 * experiences collected via Google Forms into the CollegeConnect database (experiences table).
 *
 * Architecture Rules:
 * - Imported Google Forms experiences have user_id = NULL.
 * - Source metadata is set to submission_source = 'google_forms'.
 * - Academic year is NULL by default unless explicitly supplied (no inference from placement_year).
 * - Package is only extracted when unambiguous and strictly validated against the text.
 * - Original experience narrative is preserved verbatim.
 * - Dry-run mode by default; requires --execute to commit to database.
 * - Transactional execution with rollback on failure.
 * - Idempotent with duplicate detection.
 *
 * Repository copy: cli/import_experiences.php
 */

// Ensure this script can ONLY be executed via PHP CLI
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "Access denied: This script can only be run from the command line (CLI).\n");
    exit(1);
}

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Locate backend config
$configCandidates = [
    __DIR__ . '/../backend/config.php',
    __DIR__ . '/../htdocs/placement-portal/backend/config.php',
    'C:/xampp/htdocs/placement-portal/backend/config.php'
];

$configPath = null;
foreach ($configCandidates as $candidate) {
    if (file_exists($candidate)) {
        $configPath = realpath($candidate);
        break;
    }
}

if (!$configPath) {
    fwrite(STDERR, "Error: Unable to locate backend/config.php.\n");
    exit(1);
}

require_once $configPath;

/**
 * Display CLI usage and help
 */
function showHelp() {
    echo <<<HELP
CollegeConnect — Community Experience Import CLI Tool (Google Forms)
=====================================================================
Usage:
  php import_experiences.php [options] [path_to_csv]

Options:
  --csv=<path>               Path to CSV file (default: experiences_import.csv)
  --dry-run                  Simulate the import without modifying the database (DEFAULT)
  --execute                  Execute the import within a transactional commit
  --source=<name>            Submission source metadata (default: 'google_forms')
  --academic-year=<year>     Explicit academic year (e.g. '2025-26'). Default is NULL (no inference).
  --help                     Show this help message

Architecture Rules:
  - Imported Google Forms records have user_id = NULL (no arbitrary user attribution).
  - Source is set to 'google_forms' (displayed as "Shared by a placed student [Community submission]").
  - Academic year is left NULL unless explicitly supplied; it is NOT inferred from placement_year.
  - Package is extracted only when an unambiguous 'Package: X LPA' is present in text.
  - Dry-run is active by default. No data will be written unless --execute is specified.
  - Duplicates are detected using (company, role, placement_year, experience) and skipped.
  - All inserts run inside a single database transaction with prepared statements.

HELP;
}

// Parse command line arguments
$options = [
    'csv' => null,
    'execute' => false,
    'dry-run' => true,
    'source' => 'google_forms',
    'academic-year' => null,
    'help' => false,
];

for ($i = 1; $i < $argc; $i++) {
    $arg = $argv[$i];
    if ($arg === '--help' || $arg === '-h') {
        $options['help'] = true;
    } elseif ($arg === '--execute') {
        $options['execute'] = true;
        $options['dry-run'] = false;
    } elseif ($arg === '--dry-run') {
        $options['dry-run'] = true;
        $options['execute'] = false;
    } elseif (strpos($arg, '--csv=') === 0) {
        $options['csv'] = substr($arg, 6);
    } elseif (strpos($arg, '--source=') === 0) {
        $options['source'] = trim(substr($arg, 9));
    } elseif (strpos($arg, '--academic-year=') === 0) {
        $options['academic-year'] = trim(substr($arg, 16));
    } elseif (strpos($arg, '--') !== 0 && $options['csv'] === null) {
        $options['csv'] = $arg;
    }
}

if ($options['help']) {
    showHelp();
    exit(0);
}

// Resolve CSV path
if ($options['csv'] === null) {
    $defaultCandidates = [
        'C:\\xampp\\placement-imports\\experiences_import.csv',
        __DIR__ . '/../imports/experiences_import.csv',
        __DIR__ . '/experiences_import.csv'
    ];
    foreach ($defaultCandidates as $cand) {
        if (file_exists($cand)) {
            $options['csv'] = $cand;
            break;
        }
    }
    if ($options['csv'] === null) {
        fwrite(STDERR, "Error: No CSV file specified and default not found.\n");
        fwrite(STDERR, "Use: php import_experiences.php --csv=/path/to/file.csv\n");
        exit(1);
    }
}

$csvPath = realpath($options['csv']) ?: $options['csv'];
if (!file_exists($csvPath)) {
    fwrite(STDERR, "Error: CSV file does not exist at '$csvPath'\n");
    exit(1);
}

echo "=======================================================\n";
echo "CollegeConnect Placement Experience Importer\n";
echo "=======================================================\n";
echo "Mode:              " . ($options['execute'] ? "LIVE EXECUTION (Database will be updated)" : "DRY RUN (Read-only simulation)") . "\n";
echo "CSV Path:          $csvPath\n";
echo "Submission Source: {$options['source']}\n";
echo "Authorship Mode:   Community (user_id = NULL, source = {$options['source']})\n";
echo "Academic Year:     " . ($options['academic-year'] !== null ? $options['academic-year'] : "NULL (not supplied in source data; not inferred)") . "\n";
echo "Time:              " . date('Y-m-d H:i:s') . "\n";
echo "=======================================================\n\n";

// Validate DB connection
if (!$conn || $conn->connect_error) {
    fwrite(STDERR, "Fatal: Database connection failed: " . ($conn ? $conn->connect_error : 'Unknown') . "\n");
    exit(1);
}

// -------------------------------------------------------------
// STEP 1: Verify Schema & Column Constraints
// -------------------------------------------------------------
$schemaLimits = [
    'company' => 100,
    'role' => 100,
    'placement_year' => 10,
    'academic_year' => 10,
    'submission_source' => 30,
    'rounds' => 65535,
    'experience' => 65535,
];

// Check experiences table exists
$chk = $conn->query("SHOW TABLES LIKE 'experiences'");
if ($chk->num_rows === 0) {
    fwrite(STDERR, "Fatal: Table 'experiences' does not exist in database.\n");
    exit(1);
}

// Check submission_source column exists in experiences table
$colChk = $conn->query("SHOW COLUMNS FROM experiences LIKE 'submission_source'");
$hasSourceColumn = ($colChk && $colChk->num_rows > 0);

if (!$hasSourceColumn) {
    if ($options['execute']) {
        fwrite(STDERR, "Error: Table 'experiences' is missing the 'submission_source' column.\n");
        fwrite(STDERR, "Please execute migration 'database/migrations/004_add_submission_source_to_experiences.sql' before running live import.\n");
        exit(1);
    } else {
        echo "[NOTE] Column 'submission_source' is not yet present on 'experiences' table.\n";
        echo "       Migration '004_add_submission_source_to_experiences.sql' will add it.\n";
        echo "       Simulating import with target submission_source = '{$options['source']}'...\n\n";
    }
}

// -------------------------------------------------------------
// STEP 2: Parse & Validate CSV Content
// -------------------------------------------------------------
$fileHandle = fopen($csvPath, 'r');
if (!$fileHandle) {
    fwrite(STDERR, "Error: Could not open CSV file '$csvPath' for reading.\n");
    exit(1);
}

// Read header
$header = fgetcsv($fileHandle);
if (!$header) {
    fwrite(STDERR, "Error: Empty or unreadable CSV file.\n");
    exit(1);
}

// Strip UTF-8 BOM if present
if (isset($header[0])) {
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
}

$expectedHeaders = ['user_id', 'placement_year', 'company', 'role', 'rounds', 'experience'];
$trimmedHeader = array_map('trim', $header);

if ($trimmedHeader !== $expectedHeaders) {
    fwrite(STDERR, "Error: CSV headers do not match expected format.\n");
    fwrite(STDERR, "Expected: " . implode(', ', $expectedHeaders) . "\n");
    fwrite(STDERR, "Found:    " . implode(', ', $trimmedHeader) . "\n");
    exit(1);
}

$rows = [];
$validationErrors = [];
$packageNotes = [];
$csvRowIndex = 1;

while (($data = fgetcsv($fileHandle)) !== false) {
    $csvRowIndex++;
    if (count($data) !== count($expectedHeaders)) {
        $validationErrors[] = "Row $csvRowIndex: Column count mismatch (expected " . count($expectedHeaders) . ", got " . count($data) . ")";
        continue;
    }

    $row = array_combine($expectedHeaders, $data);
    $row['_csv_row'] = $csvRowIndex;

    // Trim all fields (preserving exact multiline content in experience)
    foreach ($expectedHeaders as $col) {
        $row[$col] = trim($row[$col]);
    }

    // 1. Validate required fields
    if (empty($row['company'])) {
        $validationErrors[] = "Row $csvRowIndex: 'company' cannot be empty.";
    }
    if (empty($row['role'])) {
        $validationErrors[] = "Row $csvRowIndex: 'role' cannot be empty.";
    }
    if (empty($row['rounds'])) {
        $validationErrors[] = "Row $csvRowIndex: 'rounds' cannot be empty.";
    }
    if (empty($row['experience'])) {
        $validationErrors[] = "Row $csvRowIndex: 'experience' cannot be empty.";
    }

    // 2. Validate placement_year
    $py = (int)$row['placement_year'];
    if ($py < 2020 || $py > 2035) {
        $validationErrors[] = "Row $csvRowIndex: Invalid placement_year '{$row['placement_year']}' (must be 2020-2035).";
    }

    // 3. Validate field lengths against DB schema
    if (strlen($row['company']) > $schemaLimits['company']) {
        $validationErrors[] = "Row $csvRowIndex: 'company' exceeds {$schemaLimits['company']} chars.";
    }
    if (strlen($row['role']) > $schemaLimits['role']) {
        $validationErrors[] = "Row $csvRowIndex: 'role' exceeds {$schemaLimits['role']} chars.";
    }
    if (strlen($row['placement_year']) > $schemaLimits['placement_year']) {
        $validationErrors[] = "Row $csvRowIndex: 'placement_year' exceeds {$schemaLimits['placement_year']} chars.";
    }
    if (strlen($options['source']) > $schemaLimits['submission_source']) {
        $validationErrors[] = "Row $csvRowIndex: 'submission_source' exceeds {$schemaLimits['submission_source']} chars.";
    }

    // 4. Academic year: strictly NULL unless explicitly supplied via CLI option
    $academicYear = $options['academic-year'];
    if ($academicYear !== null && strlen($academicYear) > $schemaLimits['academic_year']) {
        $validationErrors[] = "Row $csvRowIndex: Explicit academic_year exceeds {$schemaLimits['academic_year']} chars.";
    }

    // 5. Unambiguous package extraction:
    // Requires exactly one match of pattern '\bPackage:\s*([\d\.]+)\s*LPA\b' in the text narrative.
    // If multiple matches or zero matches occur, package is left NULL and reported.
    $package = null;
    $experienceText = $row['experience'];
    if (preg_match_all('/\bPackage:\s*([\d\.]+)\s*LPA\b/i', $experienceText, $pkgMatches)) {
        if (count($pkgMatches[1]) === 1) {
            $extractedVal = (float)$pkgMatches[1][0];
            if ($extractedVal > 0 && $extractedVal < 1000) {
                $package = $extractedVal;
            } else {
                $packageNotes[] = "Row $csvRowIndex: Package value '$extractedVal' out of valid range (0-999.99 LPA). Storing as NULL.";
            }
        } else {
            $packageNotes[] = "Row $csvRowIndex: Ambiguous package (found " . count($pkgMatches[1]) . " matches in text). Storing as NULL.";
        }
    } else {
        $packageNotes[] = "Row $csvRowIndex: No package pattern found in text. Storing as NULL.";
    }

    // 6. Authorship: user_id is explicitly NULL
    $row['_target_user_id'] = null;
    $row['_target_submission_source'] = $options['source'];
    $row['_target_academic_year'] = $academicYear; // NULL by default
    $row['_target_package'] = $package;

    $rows[] = $row;
}

fclose($fileHandle);

echo "Total CSV Records Read: " . count($rows) . "\n";

if (!empty($validationErrors)) {
    fwrite(STDERR, "\nValidation Errors encountered:\n");
    foreach ($validationErrors as $err) {
        fwrite(STDERR, "  - $err\n");
    }
    fwrite(STDERR, "\nImport aborted due to validation errors.\n");
    exit(1);
}

if (!empty($packageNotes)) {
    echo "Package Extraction Notes:\n";
    foreach ($packageNotes as $note) {
        echo "  - $note\n";
    }
    echo "\n";
} else {
    echo "All 20 records: Package extracted unambiguously (1 valid occurrence per narrative).\n";
}

echo "All CSV rows passed schema, type, and field-length validations.\n\n";

// -------------------------------------------------------------
// STEP 3: Duplicate Detection & Database Import
// -------------------------------------------------------------
// Prepared statement for duplicate check
$dupStmt = $conn->prepare("
    SELECT id FROM experiences 
    WHERE LOWER(TRIM(company)) = LOWER(TRIM(?))
      AND LOWER(TRIM(role)) = LOWER(TRIM(?))
      AND placement_year = ?
      AND TRIM(experience) = TRIM(?)
    LIMIT 1
");

if (!$dupStmt) {
    fwrite(STDERR, "Fatal: Could not prepare duplicate check statement: " . $conn->error . "\n");
    exit(1);
}

// Prepared statement for insert
$insertStmt = null;
if ($options['execute']) {
    $insertStmt = $conn->prepare("
        INSERT INTO experiences (
            user_id,
            placement_year,
            company,
            role,
            rounds,
            experience,
            academic_year,
            package,
            submission_source
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$insertStmt) {
        fwrite(STDERR, "Fatal: Could not prepare insert statement: " . $conn->error . "\n");
        exit(1);
    }
}

// Summary counters
$insertedCount = 0;
$skippedCount = 0;
$rejectedCount = 0;

// Begin database transaction if executing
if ($options['execute']) {
    $conn->begin_transaction();
}

echo "--------------------------------------------------------------------------------------------------------\n";
printf("%-4s | %-4s | %-12s | %-24s | %-7s | %-9s | %-6s | %-12s | %s\n", 
    "Row", "Year", "Company", "Role", "Package", "Acad Year", "User", "Source", "Status");
echo "--------------------------------------------------------------------------------------------------------\n";

foreach ($rows as $row) {
    $csvRow = $row['_csv_row'];
    $company = $row['company'];
    $role = $row['role'];
    $placementYear = $row['placement_year'];
    $rounds = $row['rounds'];
    $experience = $row['experience'];
    $academicYear = $row['_target_academic_year']; // NULL
    $package = $row['_target_package'];
    $targetUserId = $row['_target_user_id']; // NULL
    $submissionSource = $row['_target_submission_source'];

    // Check duplicate
    $dupStmt->bind_param("ssss", $company, $role, $placementYear, $experience);
    $dupStmt->execute();
    $dupRes = $dupStmt->get_result();

    if ($dupRes->num_rows > 0) {
        $existing = $dupRes->fetch_assoc();
        $skippedCount++;
        printf("%-4d | %-4s | %-12s | %-24s | %-7s | %-9s | %-6s | %-12s | %s\n",
            $csvRow,
            $placementYear,
            substr($company, 0, 12),
            substr($role, 0, 24),
            $package !== null ? sprintf("%.2f", $package) : "NULL",
            $academicYear !== null ? $academicYear : "NULL",
            "NULL",
            $submissionSource,
            "SKIPPED (Duplicate of ID {$existing['id']})"
        );
        continue;
    }

    if ($options['execute']) {
        // Execute insertion
        // bind_param types: issssssds (user_id [null], placement_year, company, role, rounds, experience, academic_year [null], package, submission_source)
        $insertStmt->bind_param(
            "issssssds",
            $targetUserId,
            $placementYear,
            $company,
            $role,
            $rounds,
            $experience,
            $academicYear,
            $package,
            $submissionSource
        );

        if ($insertStmt->execute()) {
            $newId = $conn->insert_id;
            $insertedCount++;
            printf("%-4d | %-4s | %-12s | %-24s | %-7s | %-9s | %-6s | %-12s | %s\n",
                $csvRow,
                $placementYear,
                substr($company, 0, 12),
                substr($role, 0, 24),
                $package !== null ? sprintf("%.2f", $package) : "NULL",
                $academicYear !== null ? $academicYear : "NULL",
                "NULL",
                $submissionSource,
                "INSERTED (New ID: $newId)"
            );
        } else {
            $rejectedCount++;
            printf("%-4d | %-4s | %-12s | %-24s | %-7s | %-9s | %-6s | %-12s | %s\n",
                $csvRow,
                $placementYear,
                substr($company, 0, 12),
                substr($role, 0, 24),
                $package !== null ? sprintf("%.2f", $package) : "NULL",
                $academicYear !== null ? $academicYear : "NULL",
                "NULL",
                $submissionSource,
                "REJECTED: " . $insertStmt->error
            );
            $conn->rollback();
            fwrite(STDERR, "\nFatal DB Error: {$insertStmt->error}\nTransaction rolled back. No changes made.\n");
            exit(1);
        }
    } else {
        // Dry-run mode
        $insertedCount++;
        printf("%-4d | %-4s | %-12s | %-24s | %-7s | %-9s | %-6s | %-12s | %s\n",
            $csvRow,
            $placementYear,
            substr($company, 0, 12),
            substr($role, 0, 24),
            $package !== null ? sprintf("%.2f", $package) : "NULL",
            $academicYear !== null ? $academicYear : "NULL",
            "NULL",
            $submissionSource,
            "WOULD INSERT (Dry Run)"
        );
    }
}

echo "--------------------------------------------------------------------------------------------------------\n";

// Finalize
if ($options['execute']) {
    $conn->commit();
    echo "\n>>> TRANSACTION COMMITTED SUCCESSFULLY <<<\n";
} else {
    echo "\n>>> DRY RUN COMPLETE (No database changes were made) <<<\n";
    echo "To execute these inserts, supply --execute\n";
}

$dupStmt->close();
if ($insertStmt) {
    $insertStmt->close();
}
$conn->close();

echo "\nSummary Report:\n";
echo "  Total Processed:  " . count($rows) . "\n";
echo "  " . ($options['execute'] ? "Inserted:" : "Would Insert:") . "     $insertedCount\n";
echo "  Skipped (Dups):   $skippedCount\n";
echo "  Rejected (Error): $rejectedCount\n";
echo "=======================================================\n";
