<?php
include "backend/config.php";
require_once "includes/company_helper.php";

$year = trim($_GET['year'] ?? '');
$company = trim($_GET['company'] ?? '');
$source = trim($_GET['source'] ?? '');

// Base SQL Query using Prepared Statements
$sql = "SELECT 
            company,
            academic_year,
            placement_year,
            submission_source,
            COALESCE(academic_year, CONCAT('Placed ', placement_year)) AS display_year,
            COUNT(*) AS total_students,
            MIN(package) AS min_package,
            MAX(package) AS max_package
        FROM experiences
        WHERE 1=1";

$params = [];
$types = "";

if (!empty($company)) {
    // Escape LIKE special wildcards
    $companyParam = '%' . str_replace(['%', '_'], ['\%', '\_'], $company) . '%';
    $sql .= " AND company LIKE ?";
    $params[] = $companyParam;
    $types .= "s";
}

if (!empty($year)) {
    $yearParam = '%' . str_replace(['%', '_'], ['\%', '\_'], $year) . '%';
    // Match either academic_year (e.g. '2025-26') or placement_year (e.g. '2026')
    $sql .= " AND (academic_year LIKE ? OR placement_year = ?)";
    $params[] = $yearParam;
    $params[] = $year;
    $types .= "ss";
}

if (!empty($source)) {
    $sql .= " AND submission_source = ?";
    $params[] = $source;
    $types .= "s";
}

$sql .= " GROUP BY company, display_year, submission_source ORDER BY display_year DESC, company ASC";

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$cardRows = [];
$totalPlacedCount = 0;
$totalCommunityCount = 0;
$totalPortalCount = 0;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $cardRows[] = $row;
        $count = (int)$row['total_students'];
        $totalPlacedCount += $count;
        if ($row['submission_source'] === 'google_forms') {
            $totalCommunityCount += $count;
        } else {
            $totalPortalCount += $count;
        }
    }
}
$stmt->close();

$pageTitle = 'Company Insights — CollegeConnect';
$activePage = 'companies';
include "includes/header.php";
?>

<div class="container page-hero">
    <span class="section-eyebrow">Insights</span>
    <h1>Company insights</h1>
    <p class="text-muted mb-0">Compare placement counts, package ranges, and contributor sources across campus drives.</p>
</div>

<div class="container pb-5">

    <form method="GET" class="filter-bar mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Company</label>
                <input type="text" name="company" class="form-control"
                    value="<?php echo htmlspecialchars($company); ?>"
                    placeholder="Search company (e.g. TCS, Infosys)">
            </div>
            <div class="col-md-3">
                <label class="form-label">Year</label>
                <input type="text" name="year" class="form-control"
                    value="<?php echo htmlspecialchars($year); ?>"
                    placeholder="e.g. 2026 or 2025-26">
            </div>
            <div class="col-md-3">
                <label class="form-label">Submission source</label>
                <select name="source" class="form-select">
                    <option value="">All sources (Login & Community)</option>
                    <option value="portal" <?php echo ($source === 'portal' ? 'selected' : ''); ?>>Student / Senior login</option>
                    <option value="google_forms" <?php echo ($source === 'google_forms' ? 'selected' : ''); ?>>Community submission</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Search</button>
                <a href="companies.php" class="btn btn-secondary flex-fill">Clear</a>
            </div>
        </div>
    </form>

    <?php if (!empty($cardRows)) { ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 p-3 bg-white rounded border">
            <div class="text-muted" style="font-size: 0.95rem;">
                Showing <strong style="color: var(--cc-navy);"><?php echo count($cardRows); ?></strong> insight cards representing <strong style="color: var(--cc-navy);"><?php echo $totalPlacedCount; ?></strong> placed students:
                <span class="badge bg-light text-primary border ms-2" style="font-weight: 500;">
                    <?php echo $totalPortalCount; ?> from Student Login
                </span>
                <span class="badge bg-light text-secondary border ms-1" style="font-weight: 500;">
                    <?php echo $totalCommunityCount; ?> from Community Submissions
                </span>
            </div>
        </div>
    <?php } ?>

    <div class="row g-4">
    <?php
    if (!empty($cardRows)) {
        foreach ($cardRows as $row) {
            $companyName = $row['company'];
            $companyDisplayName = (strlen($companyName) <= 4) ? strtoupper($companyName) : ucwords($companyName);
            $academicYear = $row['academic_year'];
            $placementYear = $row['placement_year'];
            $submissionSource = $row['submission_source'];
            $isCommunity = ($submissionSource === 'google_forms');
            
            // Resolve display year so it is never blank
            if (!empty($academicYear)) {
                $yearDisplay = $academicYear;
            } elseif (!empty($placementYear)) {
                $yearDisplay = 'Placed in ' . $placementYear;
            } else {
                $yearDisplay = 'Year not specified';
            }

            $totalStudents = (int)$row['total_students'];
            $minPkg = $row['min_package'];
            $maxPkg = $row['max_package'];
    ?>
        <div class="col-md-6 col-lg-4">
            <div class="card company-card">
                <div class="d-flex justify-content-between align-items-start mb-2 gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <?php 
                        $cardLogo = getCompanyLogo($companyName);
                        if ($cardLogo) { ?>
                            <div style="width: 36px; height: 36px; min-width: 36px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; padding: 3px; display: flex; align-items: center; justify-content: center;">
                                <img src="<?php echo $cardLogo; ?>" alt="<?php echo htmlspecialchars($companyDisplayName); ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                            </div>
                        <?php } ?>
                        <h5 class="mb-0">
                            <a href="company.php?name=<?php echo urlencode($companyName); ?>">
                                <?php echo htmlspecialchars($companyDisplayName); ?>
                            </a>
                        </h5>
                    </div>
                    <?php if ($isCommunity) { ?>
                        <span class="badge bg-light text-secondary border text-nowrap" style="font-size: 0.72rem; font-weight: 500;">
                            Community submission
                        </span>
                    <?php } else { ?>
                        <span class="badge bg-light text-primary border text-nowrap" style="font-size: 0.72rem; font-weight: 500;">
                            Student/Senior login
                        </span>
                    <?php } ?>
                </div>

                <div class="meta-row">
                    <span>Year: <strong style="color: var(--cc-navy);"><?php echo htmlspecialchars($yearDisplay); ?></strong></span>
                </div>
                <div class="meta-row">
                    <span>Students placed: <strong style="color: var(--cc-navy);"><?php echo $totalStudents; ?></strong></span>
                </div>
                <div class="meta-row mb-3">
                    <span>
                        Package:
                        <strong style="color: var(--cc-navy);">
                        <?php
                        if (!is_null($minPkg) && $minPkg !== '') {
                            if ($minPkg == $maxPkg) {
                                echo htmlspecialchars($minPkg) . ' LPA';
                            } else {
                                echo htmlspecialchars($minPkg) . ' – ' . htmlspecialchars($maxPkg) . ' LPA';
                            }
                        } else {
                            echo 'Not available';
                        }
                        ?>
                        </strong>
                    </span>
                </div>

                <a href="company.php?name=<?php echo urlencode($companyName); ?>" class="btn btn-outline-primary btn-sm align-self-start mt-auto">
                    View experiences
                </a>
            </div>
        </div>
    <?php
        }
    } else {
        echo '<div class="col-12"><div class="empty-state"><p class="mb-2">No company insights found for these filters.</p><a href="companies.php" class="btn btn-primary btn-sm">Reset filters</a></div></div>';
    }
    ?>
    </div>
</div>

<?php include "includes/footer.php"; ?>
