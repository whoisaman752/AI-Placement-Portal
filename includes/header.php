<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'CollegeConnect';
$activePage = $activePage ?? '';
$bodyClass = $bodyClass ?? '';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo htmlspecialchars($pageTitle); ?></title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,650;9..144,700&family=Outfit:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/../css/style.css'); ?>">
    <?php if (isset($extraCss)) { echo '<link rel="stylesheet" href="' . htmlspecialchars($extraCss) . '">'; } ?>
</head>

<body class="<?php echo htmlspecialchars($bodyClass); ?>">

<!-- =========================================================
     V2.0 NAVBAR
========================================================= -->

<nav class="navbar navbar-expand-lg cc-navbar sticky-top">
    <div class="container">

        <!-- BRAND -->
        <a class="cc-brand navbar-brand" href="index.php">
            🎓 CollegeConnect
        </a>

        <!-- MOBILE TOGGLE -->
        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav"
                aria-controls="mainNav"
                aria-expanded="false"
                aria-label="Toggle navigation">

            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- NAVIGATION -->
        <div class="collapse navbar-collapse" id="mainNav">

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">

                <!-- HOME -->
                <li class="nav-item">
                    <a class="nav-link<?php echo $activePage === 'home' ? ' active' : ''; ?>"
                       href="index.php">
                        Home
                    </a>
                </li>


                <!-- EXPLORE DROPDOWN -->
                <li class="nav-item dropdown">

                    <a class="nav-link dropdown-toggle<?php echo in_array($activePage, ['experiences', 'companies']) ? ' active' : ''; ?>"
                       href="#"
                       id="exploreDropdown"
                       role="button"
                       data-bs-toggle="dropdown"
                       aria-expanded="false">

                        Explore
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end"
                        aria-labelledby="exploreDropdown">

                        <li>
                            <a class="dropdown-item"
                               href="experiences.php">

                                <strong>Experiences</strong>
                                <small class="text-muted d-block">
                                    Real placement experiences
                                </small>

                            </a>
                        </li>

                        <li>
                            <a class="dropdown-item"
                               href="companies.php">

                                <strong>Companies</strong>
                                <small class="text-muted d-block">
                                    Explore company insights
                                </small>

                            </a>
                        </li>

                    </ul>

                </li>


                <!-- AI TOOLS DROPDOWN -->
                <li class="nav-item dropdown">

                    <a class="nav-link dropdown-toggle<?php echo in_array($activePage, ['ai-resume', 'cv-enhancer']) ? ' active' : ''; ?>"
                       href="#"
                       id="aiToolsDropdown"
                       role="button"
                       data-bs-toggle="dropdown"
                       aria-expanded="false">

                        AI Tools
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end"
                        aria-labelledby="aiToolsDropdown">

                        <li>
                            <a class="dropdown-item"
                               href="ai-resume.php">

                                <strong>AI Resume</strong>
                                <small class="text-muted d-block">
                                    Analyze your resume with ATS
                                </small>

                            </a>
                        </li>

                        <li>
                            <a class="dropdown-item"
                               href="cv-enhancer.php">

                                <strong>CV Enhancer</strong>
                                <small class="text-muted d-block">
                                    Improve your CV using AI
                                </small>

                            </a>
                        </li>

                    </ul>

                </li>


                <!-- PREPARE DROPDOWN -->
                <li class="nav-item dropdown">

                    <a class="nav-link dropdown-toggle<?php echo in_array($activePage, ['mock-tests', 'performance']) ? ' active' : ''; ?>"
                       href="#"
                       id="prepareDropdown"
                       role="button"
                       data-bs-toggle="dropdown"
                       aria-expanded="false">

                        Prepare
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end"
                        aria-labelledby="prepareDropdown">

                        <li>
                            <a class="dropdown-item"
                               href="mock-tests.php">

                                <strong>Mock Tests</strong>
                                <small class="text-muted d-block">
                                    Practice aptitude and coding
                                </small>

                            </a>
                        </li>

                        <li>
                            <a class="dropdown-item"
                               href="performance.php">

                                <strong>Performance</strong>
                                <small class="text-muted d-block">
                                    Track your test performance
                                </small>

                            </a>
                        </li>

                    </ul>

                </li>


                <!-- PROFILE -->
                <?php if (isset($_SESSION['user_id'])) { ?>

                    <li class="nav-item dropdown">

                        <a class="nav-link dropdown-toggle"
                           href="#"
                           id="profileDropdown"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">

                            <?php echo htmlspecialchars($_SESSION['name'] ?? 'Student'); ?>

                        </a>

                        <ul class="dropdown-menu dropdown-menu-end"
                            aria-labelledby="profileDropdown">

                            <li>
                                <a class="dropdown-item"
                                   href="profile.php">
                                    Profile
                                </a>
                            </li>

                            <li>
                                <hr class="dropdown-divider">
                            </li>

                            <li>
                                <a class="dropdown-item text-danger"
                                   href="backend/logout.php">
                                    Logout
                                </a>
                            </li>

                        </ul>

                    </li>

                <?php } else { ?>

                    <!-- LOGIN -->
                    <li class="nav-item">
                        <a class="nav-link<?php echo $activePage === 'login' ? ' active' : ''; ?>"
                           href="login.php">
                            Login
                        </a>
                    </li>

                    <!-- SIGN UP -->
                    <li class="nav-item">
                        <a href="signup.php"
                           class="nav-link btn-nav-cta">
                            Sign up
                        </a>
                    </li>

                <?php } ?>

            </ul>

        </div>
    </div>
</nav>

