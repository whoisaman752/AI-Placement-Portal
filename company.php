<?php
include "backend/config.php";
require_once "includes/company_helper.php";

$company = trim($_GET['name'] ?? '');
$companyDisplayName = (strlen($company) <= 4) ? strtoupper($company) : ucwords($company);

if (strcasecmp($company, 'Capgemini') === 0 || strcasecmp($company, 'capgemeni') === 0) {
    $sql = "SELECT e.*, u.name AS student_name
            FROM experiences e
            LEFT JOIN users u ON e.user_id = u.id
            WHERE LOWER(e.company) IN ('capgemini', 'capgemeni')
            ORDER BY e.id DESC";
    $stmt = $conn->prepare($sql);
} else {
    $sql = "SELECT e.*, u.name AS student_name
            FROM experiences e
            LEFT JOIN users u ON e.user_id = u.id
            WHERE LOWER(e.company) = LOWER(?)
            ORDER BY e.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $company);
}
$stmt->execute();
$result = $stmt->get_result();

$pageTitle = $companyDisplayName . ' Experiences — CollegeConnect';
$activePage = 'companies';
include "includes/header.php";
?>

<div class="container page-hero">
    <div class="breadcrumb-nav">
        <a href="companies.php">Companies</a> / <?php echo htmlspecialchars($companyDisplayName); ?>
    </div>
    <div class="d-flex align-items-center gap-3 mt-2">
        <?php 
        $cdLogo = getCompanyLogo($company);
        if ($cdLogo) { ?>
            <div style="width: 54px; height: 54px; min-width: 54px; border-radius: 12px; background: #fff; border: 1px solid var(--cc-border); padding: 5px; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 8px rgba(0,0,0,0.06);">
                <img src="<?php echo $cdLogo; ?>" alt="<?php echo htmlspecialchars($companyDisplayName); ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
            </div>
        <?php } ?>
        <div>
            <h1 class="mb-0"><?php echo htmlspecialchars($companyDisplayName); ?></h1>
            <p class="text-muted mb-0">Placement experiences from student logins and community contributors.</p>
        </div>
    </div>
</div>

<div class="container pb-5">
    <?php
    if ($result && $result->num_rows > 0) {
        $totalCount = $result->num_rows;
        echo '<p class="text-muted mb-4">Showing <strong>' . $totalCount . '</strong> experience' . ($totalCount === 1 ? '' : 's') . ' for ' . htmlspecialchars($companyDisplayName) . '.</p>';
        
        while ($row = $result->fetch_assoc()) {
            $isCommunity = empty($row['user_id']) && (($row['submission_source'] ?? '') === 'google_forms');
            $authorName = $isCommunity ? 'Shared by a placed student' : (!empty($row['student_name']) ? $row['student_name'] : 'Shared by a placed student');
            $rounds = !empty($row['rounds']) ? explode(",", $row['rounds']) : [];
    ?>
        <article class="card feed-card mb-4">
            <h5 class="mb-2" style="font-size: 1.2rem; color: var(--cc-navy);">
                <?php echo htmlspecialchars($row['role']); ?>
            </h5>

            <p class="text-muted mb-3 d-flex align-items-center flex-wrap gap-2">
                <strong><?php echo htmlspecialchars($authorName); ?></strong>
                <?php if ($isCommunity) { ?>
                    <span class="badge bg-light text-secondary border" style="font-size: 0.72rem; font-weight: 500;">Community submission</span>
                <?php } else { ?>
                    <span class="badge bg-light text-primary border" style="font-size: 0.72rem; font-weight: 500;">Student/Senior login</span>
                <?php } ?>
                <span>· Placed in <?php echo htmlspecialchars($row['placement_year']); ?></span>
                <?php if (!empty($row['package'])) { ?>
                    <span>· <strong style="color: var(--cc-navy);"><?php echo htmlspecialchars($row['package']); ?> LPA</strong></span>
                <?php } ?>
            </p>

            <?php if (!empty($rounds)) { ?>
                <ul class="rounds-list mb-3">
                    <?php foreach ($rounds as $round) {
                        $r = trim($round);
                        if ($r === '') continue;
                    ?>
                        <li><?php echo htmlspecialchars($r); ?></li>
                    <?php } ?>
                </ul>
            <?php } ?>

            <p class="mb-3 text-muted">
                <?php echo htmlspecialchars(mb_strimwidth($row['experience'], 0, 160, '…')); ?>
            </p>

            <a href="view_experience.php?id=<?php echo $row['id']; ?>" class="btn btn-outline-primary btn-sm align-self-start">
                Read full experience
            </a>
        </article>
    <?php
        }
    } else {
        echo '<div class="empty-state text-center p-4">
                <p class="mb-3 text-muted">No placement experiences have been submitted for <strong>' . htmlspecialchars($companyDisplayName) . '</strong> yet.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <a href="add_experience.php?company=' . urlencode($companyDisplayName) . '" class="btn btn-success btn-sm">Share your experience</a>
                    <a href="companies.php" class="btn btn-outline-primary btn-sm">Back to companies</a>
                </div>
              </div>';
    }
    $stmt->close();
    ?>
</div>

<?php include "includes/footer.php"; ?>
