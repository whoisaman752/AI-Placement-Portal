<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'AI Resume ATS Analyzer - CollegeConnect';
$activePage = 'ai-resume';
include 'includes/header.php';
?>

<div class="container py-4">

    <!-- HERO SECTION -->
    <div class="row justify-content-center text-center mb-5">
        <div class="col-lg-8">
            <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-semibold mb-2">
                🤖 AI-Powered Career Assistant
            </span>
            <h1 class="display-5 fw-bold text-dark mb-3">AI Resume ATS Analyzer</h1>
            <p class="lead text-muted">
                Scan your resume against target job descriptions. Get instant ATS compatibility scores, skill gap breakdowns, keyword matches, and AI improvement recommendations.
            </p>
        </div>
    </div>

    <?php if (!isset($_SESSION['user_id'])) { ?>

        <!-- LOGIN PROMPT FOR GUESTS -->
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card shadow-sm border-0 rounded-4 text-center p-4">
                    <div class="fs-1 mb-3">🔒</div>
                    <h4 class="fw-bold">Sign In Required</h4>
                    <p class="text-muted mb-4">Please log in or create a student account to analyze your resume and save your ATS evaluation history.</p>
                    <div class="d-flex justify-content-center gap-3">
                        <a href="login.php" class="btn btn-primary px-4 py-2 rounded-3">Log In</a>
                        <a href="signup.php" class="btn btn-outline-primary px-4 py-2 rounded-3">Create Account</a>
                    </div>
                </div>
            </div>
        </div>

    <?php } else { ?>

        <!-- ATS INPUT FORM SECTION -->
        <div class="row justify-content-center">
            <div class="col-lg-10">

                <div id="alertContainer" class="d-none"></div>

                <div class="card shadow-sm border-0 rounded-4 mb-4">
                    <div class="card-body p-4 p-md-5">

                        <form id="atsResumeForm" enctype="multipart/form-data">

                            <div class="row g-4">

                                <!-- STEP 1: UPLOAD RESUME -->
                                <div class="col-md-6">
                                    <h5 class="fw-bold mb-3 d-flex align-items-center gap-2">
                                        <span class="badge bg-primary rounded-circle">1</span> Upload Your Resume
                                    </h5>

                                    <!-- Drag & Drop Zone -->
                                    <div id="dragDropArea" class="border border-2 border-dashed rounded-4 p-4 text-center bg-light cursor-pointer">
                                        <div class="fs-2 text-primary mb-2">📄</div>
                                        <h6 class="fw-semibold mb-1">Drag & Drop your Resume here</h6>
                                        <p class="text-muted small mb-3">Supports PDF & DOCX formats (Max 10MB)</p>
                                        <label for="resumeFile" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                            Browse File
                                        </label>
                                        <input type="file" id="resumeFile" name="resume_file" class="d-none" accept=".pdf,.docx,.doc">
                                    </div>

                                    <!-- Selected File Badge -->
                                    <div id="selectedFileBadge" class="p-3 bg-primary-subtle text-primary border border-primary-subtle rounded-3 d-none d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center gap-2 text-truncate me-2">
                                            <span class="fs-5">📌</span>
                                            <span id="fileNameDisplay" class="fw-medium text-truncate">resume.pdf</span>
                                        </div>
                                        <button type="button" id="removeFileBtn" class="btn-close text-danger" aria-label="Remove"></button>
                                    </div>
                                </div>


                                <!-- STEP 2: JOB DESCRIPTION -->
                                <div class="col-md-6">
                                    <h5 class="fw-bold mb-3 d-flex align-items-center gap-2">
                                        <span class="badge bg-primary rounded-circle">2</span> Target Job Description
                                    </h5>

                                    <div class="mb-3">
                                        <label for="jdTitle" class="form-label small fw-semibold text-muted">Job Title / Target Position (Optional)</label>
                                        <input type="text" id="jdTitle" name="jd_title" class="form-control rounded-3" placeholder="e.g. Software Development Engineer (SDE)">
                                    </div>

                                    <div class="mb-3">
                                        <label for="jdText" class="form-label small fw-semibold text-muted">Paste Job Description <span class="text-danger">*</span></label>
                                        <textarea id="jdText" name="jd_text" class="form-control rounded-3" rows="5" placeholder="Paste the job requirements, responsibilities, and required skills here..." required></textarea>
                                    </div>
                                </div>

                            </div>

                            <!-- SUBMIT BUTTON -->
                            <div class="mt-4 text-center">
                                <button type="submit" id="analyzeBtn" class="btn btn-primary btn-lg rounded-pill px-5 py-3 shadow-sm fw-semibold">
                                    <span id="btnSpinner" class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
                                    <span id="btnText">🔍 Analyze Resume with ATS</span>
                                </button>
                            </div>

                        </form>

                    </div>
                </div>


                <!-- RESULTS DASHBOARD CONTAINER -->
                <div id="resultsContainer" class="d-none">

                    <!-- OVERALL ATS SCORE HEADER CARD -->
                    <div class="card shadow-sm border-0 rounded-4 mb-4 bg-primary text-white overflow-hidden position-relative">
                        <div class="card-body p-4 p-md-5">
                            <div class="row align-items-center g-4">

                                <div class="col-md-4 text-center border-end-md border-white-50">
                                    <span class="text-white-50 text-uppercase fw-semibold small letter-spacing-1">Overall ATS Compatibility</span>
                                    <div class="display-2 fw-extrabold my-2">
                                        <span id="resAtsScore">0</span><small class="fs-4">/100</small>
                                    </div>
                                    <span id="atsScoreBadge" class="badge bg-white text-dark px-3 py-2 rounded-pill fw-bold fs-6">Calculating...</span>
                                </div>

                                <div class="col-md-8">
                                    <h5 class="fw-bold mb-3 text-white">Score Breakdown Architecture</h5>
                                    
                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span>Technical Skill Match (30% weight)</span>
                                            <span id="valSkillMatch" class="fw-bold">0%</span>
                                        </div>
                                        <div class="progress bg-white bg-opacity-25" style="height: 8px;">
                                            <div id="barSkillMatch" class="progress-bar bg-warning" style="width: 0%"></div>
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span>Keyword Matching (25% weight)</span>
                                            <span id="valKeywordMatch" class="fw-bold">0%</span>
                                        </div>
                                        <div class="progress bg-white bg-opacity-25" style="height: 8px;">
                                            <div id="barKeywordMatch" class="progress-bar bg-warning" style="width: 0%"></div>
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span>JD Semantic Similarity (20% weight)</span>
                                            <span id="valJdSimilarity" class="fw-bold">0%</span>
                                        </div>
                                        <div class="progress bg-white bg-opacity-25" style="height: 8px;">
                                            <div id="barJdSimilarity" class="progress-bar bg-warning" style="width: 0%"></div>
                                        </div>
                                    </div>

                                    <div>
                                        <div class="d-flex justify-content-between small mb-1">
                                            <span>Resume Structure & Completeness (15% weight)</span>
                                            <span id="valStructure" class="fw-bold">0%</span>
                                        </div>
                                        <div class="progress bg-white bg-opacity-25" style="height: 8px;">
                                            <div id="barStructure" class="progress-bar bg-warning" style="width: 0%"></div>
                                        </div>
                                    </div>

                                </div>

                            </div>
                        </div>
                    </div>


                    <!-- SKILLS & KEYWORDS ANALYSIS ROW -->
                    <div class="row g-4 mb-4">

                        <!-- MATCHED vs MISSING SKILLS -->
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 rounded-4 h-100">
                                <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                                    <h5 class="fw-bold mb-0">🎯 Skills Analysis</h5>
                                </div>
                                <div class="card-body p-4">
                                    <h6 class="fw-semibold text-success mb-2">Matched Skills</h6>
                                    <div id="matchedSkillsContainer" class="mb-4"></div>

                                    <h6 class="fw-semibold text-danger mb-2">Missing Skills (Action Required)</h6>
                                    <div id="missingSkillsContainer"></div>
                                </div>
                            </div>
                        </div>

                        <!-- MATCHED vs MISSING KEYWORDS -->
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 rounded-4 h-100">
                                <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                                    <h5 class="fw-bold mb-0">🔑 Keyword Analysis</h5>
                                </div>
                                <div class="card-body p-4">
                                    <h6 class="fw-semibold text-primary mb-2">Matched Keywords</h6>
                                    <div id="matchedKeywordsContainer" class="mb-4"></div>

                                    <h6 class="fw-semibold text-secondary mb-2">Missing Keywords</h6>
                                    <div id="missingKeywordsContainer"></div>
                                </div>
                            </div>
                        </div>

                    </div>


                    <!-- IMPROVEMENT SUGGESTIONS -->
                    <div class="card shadow-sm border-0 rounded-4 mb-5">
                        <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                            <h5 class="fw-bold mb-0">🚀 AI Improvement Recommendations</h5>
                        </div>
                        <div class="card-body p-4">
                            <div id="suggestionsContainer"></div>
                        </div>
                    </div>

                </div>

            </div>
        </div>

    <?php } ?>

</div>

<script src="js/resume.js"></script>

<?php include 'includes/footer.php'; ?>
