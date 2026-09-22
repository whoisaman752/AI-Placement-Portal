<?php
// ─── Session & Auth ────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect unauthenticated users immediately — before any output
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

include "backend/config.php";

$userId = (int) $_SESSION['user_id'];  // Always from session — never from URL/GET/POST

// ─── POST: Edit Profile ────────────────────────────────────────────────────
$successMsg = '';
$errorMsg   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {

    $newName  = trim($_POST['name']  ?? '');
    $newEmail = trim($_POST['email'] ?? '');

    // Server-side validation
    if ($newName === '') {
        $errorMsg = 'Name cannot be empty.';
    } elseif (strlen($newName) > 100) {
        $errorMsg = 'Name must be 100 characters or fewer.';
    } elseif ($newEmail === '') {
        $errorMsg = 'Email cannot be empty.';
    } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Please enter a valid email address.';
    } elseif (strlen($newEmail) > 100) {
        $errorMsg = 'Email must be 100 characters or fewer.';
    } else {
        // Check if email is taken by a different user
        $stmtCheck = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmtCheck->bind_param("si", $newEmail, $userId);
        $stmtCheck->execute();
        $stmtCheck->store_result();

        if ($stmtCheck->num_rows > 0) {
            $errorMsg = 'That email address is already in use by another account.';
        } else {
            // Update — only name and email; role is intentionally excluded
            $stmtUpd = $conn->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
            $stmtUpd->bind_param("ssi", $newName, $newEmail, $userId);

            if ($stmtUpd->execute()) {
                // Refresh session name so navbar reflects update immediately
                $_SESSION['name'] = $newName;
                $successMsg = 'Profile updated successfully.';
            } else {
                $errorMsg = 'An error occurred while updating. Please try again.';
            }
            $stmtUpd->close();
        }
        $stmtCheck->close();
    }
}

// ─── Fetch Current User ────────────────────────────────────────────────────
$stmtUser = $conn->prepare("SELECT id, name, email, role, created_at FROM users WHERE id = ?");
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();

if ($resultUser->num_rows === 0) {
    // Session references a non-existent user — destroy and redirect
    session_destroy();
    header("Location: login.php");
    exit();
}

$user = $resultUser->fetch_assoc();
$stmtUser->close();

// ─── Fetch User's Experiences ──────────────────────────────────────────────
$stmtExp = $conn->prepare(
    "SELECT id, company, role, placement_year, academic_year, package, created_at
     FROM experiences
     WHERE user_id = ?
     ORDER BY id DESC"
);
$stmtExp->bind_param("i", $userId);
$stmtExp->execute();
$resultExp  = $stmtExp->get_result();
$expCount   = $resultExp->num_rows;
$experiences = $resultExp->fetch_all(MYSQLI_ASSOC);
$stmtExp->close();

$conn->close();

// ─── Edit Mode ────────────────────────────────────────────────────────────
$editMode = (isset($_GET['edit']) && $_GET['edit'] === '1') || ($errorMsg !== '');

// ─── Page Meta ────────────────────────────────────────────────────────────
$pageTitle  = 'My Profile — CollegeConnect';
$activePage = 'profile';
include "includes/header.php";

// ─── Helpers ──────────────────────────────────────────────────────────────
function esc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

// Initials avatar (up to 2 chars)
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $i = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $i .= strtoupper(substr($parts[count($parts) - 1], 0, 1));
    }
    return $i ?: '?';
}

// Role display label
function roleLabel(string $role): string {
    return match($role) {
        'student' => 'Student',
        'senior'  => 'Senior (Placed)',
        'admin'   => 'Admin',
        default   => ucfirst($role),
    };
}
?>

<!-- =========================================================
     PAGE CONTENT
========================================================= -->

<div class="container page-hero">
    <span class="section-eyebrow">Account</span>
    <h1>My Profile</h1>
    <p class="text-muted mb-0">Manage your CollegeConnect account and placement experiences.</p>
</div>

<div class="container pb-5">

    <?php if ($successMsg !== ''): ?>
        <div class="alert alert-success mb-4" role="alert" id="profile-success-alert">
            ✓ <?php echo esc($successMsg); ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger mb-4" role="alert">
            <?php echo esc($errorMsg); ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- ── LEFT: Profile Card ──────────────────────────────────────── -->
        <div class="col-lg-4">

            <!-- Profile Header Card -->
            <div class="card profile-card mb-4">
                <div class="card-body text-center p-4">

                    <!-- Initials Avatar -->
                    <div class="profile-avatar mx-auto mb-3">
                        <?php echo esc(initials($user['name'] ?? 'U')); ?>
                    </div>

                    <h2 class="h5 mb-1" style="font-family: var(--font-display); color: var(--cc-navy);">
                        <?php echo esc($user['name'] ?? '—'); ?>
                    </h2>

                    <p class="text-muted mb-2" style="font-size: 0.9rem;">
                        <?php echo esc($user['email'] ?? '—'); ?>
                    </p>

                    <!-- Role badge (read-only display) -->
                    <span class="profile-role-badge">
                        <?php echo esc(roleLabel($user['role'] ?? '')); ?>
                    </span>

                    <p class="text-muted mt-3 mb-0" style="font-size: 0.8rem;">
                        Member since <?php echo date('F Y', strtotime($user['created_at'])); ?>
                    </p>

                    <div class="mt-4 d-grid">
                        <?php if ($editMode): ?>
                            <a href="profile.php" class="btn btn-outline-primary btn-sm">
                                Cancel Edit
                            </a>
                        <?php else: ?>
                            <a href="profile.php?edit=1" class="btn btn-primary btn-sm" id="edit-profile-btn">
                                Edit Profile
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Stats Card -->
            <div class="card mb-4">
                <div class="card-body p-4">
                    <h3 class="h6 text-muted text-uppercase mb-3"
                        style="font-size: 0.75rem; letter-spacing: 0.1em;">Quick Stats</h3>
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="text-muted" style="font-size: 0.9rem;">Experiences shared</span>
                        <span class="fw-bold" style="color: var(--cc-navy); font-size: 1.1rem;"><?php echo $expCount; ?></span>
                    </div>
                </div>
            </div>

        </div>

        <!-- ── RIGHT: Details & Experiences ───────────────────────────── -->
        <div class="col-lg-8">

            <?php if ($editMode): ?>
            <!-- ── Edit Profile Form ──────────────────────────── -->
            <div class="card mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 mb-4" style="font-family: var(--font-display); color: var(--cc-navy);">
                        Edit Profile
                    </h2>

                    <form action="profile.php" method="POST" id="edit-profile-form" novalidate>
                        <input type="hidden" name="update_profile" value="1">

                        <div class="mb-3">
                            <label class="form-label" for="edit-name">Name</label>
                            <input type="text"
                                   id="edit-name"
                                   name="name"
                                   class="form-control"
                                   value="<?php echo esc($user['name'] ?? ''); ?>"
                                   maxlength="100"
                                   required
                                   autocomplete="name">
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="edit-email">Email</label>
                            <input type="email"
                                   id="edit-email"
                                   name="email"
                                   class="form-control"
                                   value="<?php echo esc($user['email'] ?? ''); ?>"
                                   maxlength="100"
                                   required
                                   autocomplete="email">
                        </div>

                        <!-- Role: displayed read-only — cannot be changed from Profile -->
                        <div class="mb-4">
                            <label class="form-label">Role</label>
                            <div class="form-control-plaintext" style="color: var(--cc-muted); font-size: 0.95rem; padding: 0.65rem 0;">
                                <?php echo esc(roleLabel($user['role'] ?? '')); ?>
                                <small class="ms-2 text-muted" style="font-size: 0.78rem;">(cannot be changed here)</small>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-success" id="save-profile-btn">
                                Save Changes
                            </button>
                            <a href="profile.php" class="btn btn-outline-primary">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <?php else: ?>
            <!-- ── Profile Information (view mode) ───────────── -->
            <div class="card mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 mb-4" style="font-family: var(--font-display); color: var(--cc-navy);">
                        Profile Information
                    </h2>

                    <dl class="profile-dl">
                        <div class="profile-dl-row">
                            <dt>Name</dt>
                            <dd><?php echo esc($user['name'] ?? '—'); ?></dd>
                        </div>
                        <div class="profile-dl-row">
                            <dt>Email</dt>
                            <dd><?php echo esc($user['email'] ?? '—'); ?></dd>
                        </div>
                        <div class="profile-dl-row">
                            <dt>Role</dt>
                            <dd><?php echo esc(roleLabel($user['role'] ?? '')); ?></dd>
                        </div>
                        <div class="profile-dl-row">
                            <dt>Member since</dt>
                            <dd><?php echo date('d F Y', strtotime($user['created_at'])); ?></dd>
                        </div>
                    </dl>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── My Experiences ─────────────────────────────── -->
            <div class="card mb-4">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                        <h2 class="h5 mb-0" style="font-family: var(--font-display); color: var(--cc-navy);">
                            My Experiences
                        </h2>
                        <span class="profile-exp-badge">
                            <?php echo $expCount; ?> shared
                        </span>
                    </div>

                    <?php if ($expCount === 0): ?>
                        <div class="empty-state">
                            <p class="mb-3">No experiences shared yet.</p>
                            <div class="d-flex gap-2 justify-content-center flex-wrap">
                                <a href="add_experience.php" class="btn btn-success btn-sm">
                                    Share your journey
                                </a>
                                <a href="experiences.php" class="btn btn-outline-primary btn-sm">
                                    Explore Experiences
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($experiences as $exp): ?>
                            <div class="col-sm-6">
                                <div class="card exp-card h-100">
                                    <h5 class="mb-1" style="font-size: 1.05rem;">
                                        <?php echo esc(ucfirst($exp['company'])); ?>
                                    </h5>
                                    <p class="mb-2 fw-medium" style="color: var(--cc-teal); font-size: 0.9rem;">
                                        <?php echo esc($exp['role']); ?>
                                    </p>
                                    <p class="card-meta mb-2">
                                        <?php if (!empty($exp['placement_year'])): ?>
                                            Placed <?php echo esc($exp['placement_year']); ?>
                                        <?php endif; ?>
                                        <?php if (!empty($exp['academic_year'])): ?>
                                            &middot; <?php echo esc($exp['academic_year']); ?>
                                        <?php endif; ?>
                                    </p>
                                    <?php if (!empty($exp['package'])): ?>
                                        <p class="mb-2" style="font-size: 0.85rem; color: var(--cc-teal); font-weight: 600;">
                                            ₹ <?php echo number_format((float)$exp['package'], 2); ?> LPA
                                        </p>
                                    <?php endif; ?>
                                    <a href="view_experience.php?id=<?php echo (int)$exp['id']; ?>"
                                       class="btn btn-primary btn-sm mt-auto align-self-start">
                                        View Experience
                                    </a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-3 pt-2 border-top d-flex gap-2 flex-wrap">
                            <a href="experiences.php" class="btn btn-outline-primary btn-sm">
                                Explore All Experiences
                            </a>
                            <a href="add_experience.php" class="btn btn-success btn-sm">
                                Share Another
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ── V2 Feature Placeholder Cards ──────────────── -->
            <h3 class="h6 text-muted text-uppercase mb-3"
                style="font-size: 0.75rem; letter-spacing: 0.1em;">Tools &amp; Prep</h3>
            <div class="row g-3">

                <!-- AI Resume — links to existing ai-resume.php -->
                <div class="col-sm-6 col-md-4">
                    <div class="card h-100">
                        <div class="card-body p-3 d-flex flex-column">
                            <div class="profile-tool-icon mb-2">📄</div>
                            <h4 class="h6 mb-1" style="color: var(--cc-navy);">AI Resume</h4>
                            <p class="text-muted mb-3" style="font-size: 0.82rem; flex: 1;">
                                Analyze your resume with ATS scoring.
                            </p>
                            <a href="ai-resume.php" class="btn btn-outline-primary btn-sm">
                                Analyze Resume →
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Mock Tests — not yet implemented -->
                <div class="col-sm-6 col-md-4">
                    <div class="card h-100" style="opacity: 0.65;">
                        <div class="card-body p-3 d-flex flex-column">
                            <div class="profile-tool-icon mb-2">📝</div>
                            <h4 class="h6 mb-1" style="color: var(--cc-navy);">Mock Tests</h4>
                            <p class="text-muted mb-3" style="font-size: 0.82rem; flex: 1;">
                                Practice aptitude and coding rounds.
                            </p>
                            <span class="btn btn-outline-primary btn-sm disabled" aria-disabled="true">
                                Coming Soon
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Performance — not yet implemented -->
                <div class="col-sm-6 col-md-4">
                    <div class="card h-100" style="opacity: 0.65;">
                        <div class="card-body p-3 d-flex flex-column">
                            <div class="profile-tool-icon mb-2">📊</div>
                            <h4 class="h6 mb-1" style="color: var(--cc-navy);">Performance</h4>
                            <p class="text-muted mb-3" style="font-size: 0.82rem; flex: 1;">
                                Track your test performance over time.
                            </p>
                            <span class="btn btn-outline-primary btn-sm disabled" aria-disabled="true">
                                Coming Soon
                            </span>
                        </div>
                    </div>
                </div>

            </div><!-- /row tools -->

        </div><!-- /col-lg-8 -->

    </div><!-- /row -->
</div><!-- /container -->

<style>
/* ── Profile-specific styles (scoped, minimal additions) ── */
.profile-avatar {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--cc-navy) 0%, var(--cc-teal) 100%);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: var(--font-display);
    font-size: 1.6rem;
    font-weight: 700;
    letter-spacing: -0.02em;
    flex-shrink: 0;
}

.profile-role-badge {
    display: inline-block;
    font-size: 0.78rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--cc-teal);
    background: rgba(26, 122, 109, 0.1);
    border: 1px solid rgba(26, 122, 109, 0.25);
    border-radius: 6px;
    padding: 0.2rem 0.7rem;
}

.profile-exp-badge {
    display: inline-block;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--cc-navy);
    background: var(--cc-sky);
    border: 1px solid var(--cc-border);
    border-radius: 6px;
    padding: 0.2rem 0.7rem;
}

.profile-tool-icon {
    font-size: 1.5rem;
    line-height: 1;
}

/* Profile info definition list */
.profile-dl {
    margin: 0;
    padding: 0;
}

.profile-dl-row {
    display: flex;
    gap: 1rem;
    padding: 0.65rem 0;
    border-bottom: 1px solid var(--cc-border);
    flex-wrap: wrap;
}

.profile-dl-row:last-child {
    border-bottom: none;
}

.profile-dl-row dt {
    flex: 0 0 140px;
    font-weight: 600;
    font-size: 0.875rem;
    color: var(--cc-navy);
}

.profile-dl-row dd {
    flex: 1;
    margin: 0;
    font-size: 0.9rem;
    color: var(--cc-ink);
    word-break: break-word;
}

@media (max-width: 480px) {
    .profile-dl-row {
        flex-direction: column;
        gap: 0.2rem;
    }
    .profile-dl-row dt {
        flex: none;
    }
}
</style>

<?php include "includes/footer.php"; ?>
