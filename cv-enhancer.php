<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = 'AI CV Enhancer - CollegeConnect';
$activePage = 'cv-enhancer';
include 'includes/header.php';
?>

<div class="container py-4">

    <!-- HERO SECTION -->
    <div class="row justify-content-center text-center mb-5">
        <div class="col-lg-8">
            <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-semibold mb-2">
                ✨ AI CV Enhancer & Jake's Resume Generator
            </span>
            <h1 class="display-5 fw-bold text-dark mb-3">AI-Powered CV Enhancement</h1>
            <p class="lead text-muted">
                Transform weak bullet points into impactful action-driven statements, resolve ATS skill gaps with evidence validation (anti-fabrication enforced), render a professional Jake's Resume LaTeX PDF, and view real-time before vs. after ATS score improvements.
            </p>
        </div>
    </div>

    <?php if (!isset($_SESSION['user_id'])) { ?>

        <!-- GUEST LOGIN PROMPT -->
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card shadow-sm border-0 rounded-4 text-center p-4">
                    <div class="fs-1 mb-3">🔒</div>
                    <h4 class="fw-bold">Sign In Required</h4>
                    <p class="text-muted mb-4">Please log in or create a student account to enhance your CV and download Jake's Resume PDF.</p>
                    <div class="d-flex justify-content-center gap-3">
                        <a href="login.php" class="btn btn-primary px-4 py-2 rounded-3">Log In</a>
                        <a href="signup.php" class="btn btn-outline-primary px-4 py-2 rounded-3">Create Account</a>
                    </div>
                </div>
            </div>
        </div>

    <?php } else { 
        require_once __DIR__ . '/backend/cv/cv_helpers.php';
        cv_enhancer_ensure_ai_service_running();
    ?>

        <!-- STEP 1: SELECT RESUME & TARGET JD -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-10">
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-body p-4 p-md-5">
                        <h4 class="fw-bold mb-4 d-flex align-items-center gap-2">
                            <span class="badge bg-primary rounded-circle">1</span> Select or Upload Resume & Target Job Description
                        </h4>

                        <div class="row g-4">
                            <div class="col-md-6">
                                <!-- Upload New Resume Option -->
                                <div class="mb-3">
                                    <label class="form-label fw-semibold text-muted">Upload New Resume (PDF / DOCX)</label>
                                    <div id="quickUploadArea" class="border border-2 border-dashed rounded-3 p-3 text-center bg-light">
                                        <div class="fs-3 text-primary mb-1">📄</div>
                                        <div class="small fw-semibold text-dark mb-1">Drag & Drop your Resume here</div>
                                        <p class="text-muted small mb-2">Supports PDF & DOCX formats (Max 10MB)</p>
                                        <label for="quickResumeFile" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-sm">
                                            Browse File
                                        </label>
                                        <input type="file" id="quickResumeFile" class="d-none" accept=".pdf,.docx,.doc">
                                    </div>
                                    <div id="quickFileBadge" class="p-2 bg-success-subtle text-success border border-success-subtle rounded-3 mt-2 d-none d-flex justify-content-between align-items-center small">
                                        <div class="d-flex align-items-center gap-2 text-truncate me-2">
                                            <span>📌</span>
                                            <span id="quickFileName" class="fw-medium text-truncate">resume.pdf</span>
                                        </div>
                                        <button type="button" id="quickRemoveFile" class="btn-close text-danger" aria-label="Remove"></button>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="resumeSelect" class="form-label fw-semibold text-muted">Or Select Previously Uploaded Resume</label>
                                    <select id="resumeSelect" class="form-select rounded-3 p-3">
                                        <option value="">-- Select Uploaded Resume --</option>
                                    </select>
                                </div>

                                <div>
                                    <label for="analysisSelect" class="form-label fw-semibold text-muted">Or Select Past ATS Analysis</label>
                                    <select id="analysisSelect" class="form-select rounded-3 p-3">
                                        <option value="">-- Optional Past Analysis --</option>
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="jdText" class="form-label fw-semibold text-muted">Target Job Description <span class="text-danger">*</span></label>
                                <textarea id="jdText" class="form-control rounded-3" rows="9" placeholder="Paste target job requirements and responsibilities here..."></textarea>
                            </div>
                        </div>

                        <div class="mt-4 text-center">
                            <button type="button" id="generateBtn" class="btn btn-primary btn-lg rounded-pill px-5 py-3 shadow-sm fw-semibold">
                                ✨ Generate AI Enhancements
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- STEP 2: AI ENHANCEMENTS DASHBOARD -->
        <div id="enhancementsContainer" class="row justify-content-center d-none mb-5">
            <div class="col-lg-10">

                <!-- BASELINE ATS SCORE BANNER -->
                <div class="alert alert-info border-0 shadow-sm rounded-4 p-4 mb-4 d-flex align-items-center justify-content-between">
                    <div>
                        <h5 class="fw-bold mb-1">Baseline ATS Compatibility</h5>
                        <p class="mb-0 text-muted">Original ATS evaluation score before applying AI enhancements.</p>
                    </div>
                    <div class="display-5 fw-extrabold text-primary" id="baselineScoreDisplay">0%</div>
                </div>

                <!-- SUGGESTIONS LIST -->
                <div class="card shadow-sm border-0 rounded-4 mb-4">
                    <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                        <h5 class="fw-bold mb-0">💡 AI Evidence-Backed Wording Suggestions</h5>
                        <p class="text-muted small mb-0">Review suggested improvements. Enforced by Anti-Fabrication rules: only supported wording enhancements can be auto-accepted.</p>
                    </div>
                    <div class="card-body p-4">
                        <div id="suggestionsList"></div>
                    </div>
                </div>

                <!-- UNSUPPORTED SKILLS & RECOMMENDATIONS -->
                <div class="card shadow-sm border-0 rounded-4 mb-4">
                    <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                        <h5 class="fw-bold mb-0 text-danger">⚠️ Unsupported Missing Skills & Recommendations</h5>
                        <p class="text-muted small mb-0">Skills required by target JD but not found in original resume. Listed for student awareness; excluded from auto-generation to prevent resume fabrication.</p>
                    </div>
                    <div class="card-body p-4">
                        <div id="unsupportedContainer"></div>
                    </div>
                </div>

                <!-- COMPILE BUTTON -->
                <div class="text-center my-4">
                    <button type="button" id="compileBtn" class="btn btn-success btn-lg rounded-pill px-5 py-3 shadow-sm fw-semibold">
                        📄 Generate Enhanced CV (Jake's Resume LaTeX)
                    </button>
                </div>

            </div>
        </div>

        <!-- STEP 3: BEFORE VS AFTER ATS COMPARISON DASHBOARD & DOWNLOAD -->
        <div id="comparisonContainer" class="row justify-content-center d-none mb-5">
            <div class="col-lg-10">

                <div class="card shadow-sm border-0 rounded-4 mb-4">
                    <div class="card-body p-4 p-md-5">

                        <div class="text-center mb-4">
                            <span id="scoreDelta" class="badge bg-success fs-6 px-3 py-2 rounded-pill shadow-sm">+0 Points Improvement</span>
                        </div>

                        <!-- SIDE-BY-SIDE HIGH-CONTRAST SCORE COMPARISON -->
                        <div class="row align-items-stretch text-center g-4 mb-4">
                            <div class="col-md-6">
                                <div class="p-4 bg-light border rounded-4 h-100 d-flex flex-column justify-content-center align-items-center">
                                    <span class="text-muted text-uppercase fw-semibold small">Original ATS Score</span>
                                    <div class="display-3 fw-bold my-2 text-secondary" id="beforeScore">0%</div>
                                    <span class="badge bg-secondary-subtle text-secondary px-3 py-1 rounded-pill small">Baseline Measurement</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-4 bg-success-subtle border border-success-subtle rounded-4 h-100 d-flex flex-column justify-content-center align-items-center">
                                    <span class="text-success text-uppercase fw-semibold small">Enhanced ATS Score</span>
                                    <div class="display-3 fw-bold my-2 text-success" id="afterScore">0%</div>
                                    <span class="badge bg-success text-white px-3 py-1 rounded-pill small">Optimized & ATS Verified</span>
                                </div>
                            </div>
                        </div>

                        <!-- DIMENSION BREAKDOWN PROGRESS BARS -->
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between text-dark fw-medium small mb-1">
                                    <span>Technical Skill Match</span>
                                    <span id="valCompTech" class="fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress bg-secondary-subtle" style="height: 8px;">
                                    <div id="barCompTech" class="progress-bar bg-primary rounded-pill" style="width: 0%"></div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="d-flex justify-content-between text-dark fw-medium small mb-1">
                                    <span>Keyword & Phrase Match</span>
                                    <span id="valCompKw" class="fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress bg-secondary-subtle" style="height: 8px;">
                                    <div id="barCompKw" class="progress-bar bg-primary rounded-pill" style="width: 0%"></div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="d-flex justify-content-between text-dark fw-medium small mb-1">
                                    <span>JD Semantic Similarity</span>
                                    <span id="valCompSim" class="fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress bg-secondary-subtle" style="height: 8px;">
                                    <div id="barCompSim" class="progress-bar bg-primary rounded-pill" style="width: 0%"></div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="d-flex justify-content-between text-dark fw-medium small mb-1">
                                    <span>Resume Structure & Completeness</span>
                                    <span id="valCompStruct" class="fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress bg-secondary-subtle" style="height: 8px;">
                                    <div id="barCompStruct" class="progress-bar bg-primary rounded-pill" style="width: 0%"></div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="d-flex justify-content-between text-dark fw-medium small mb-1">
                                    <span>Role Alignment & Experience</span>
                                    <span id="valCompExp" class="fw-bold text-primary">0%</span>
                                </div>
                                <div class="progress bg-secondary-subtle" style="height: 8px;">
                                    <div id="barCompExp" class="progress-bar bg-primary rounded-pill" style="width: 0%"></div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- PREVIEW & DOWNLOAD CARD -->
                <div class="card shadow-sm border-0 rounded-4">
                    <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h5 class="fw-bold mb-0">📄 Enhanced Jake's Resume PDF Preview</h5>
                        <div class="d-flex gap-2">
                            <a id="openNewTabBtn" href="#" target="_blank" class="btn btn-outline-secondary rounded-pill px-3">
                                🖨️ Open in New Tab
                            </a>
                            <a id="downloadPdfBtn" href="#" target="_blank" class="btn btn-primary rounded-pill px-4 shadow-sm">
                                📥 Download PDF
                            </a>
                        </div>
                    </div>
                    <div class="card-body p-4 text-center">
                        <div class="rounded-3 overflow-hidden border" style="height: 780px; background: #525659;">
                            <iframe id="pdfPreviewFrame" src="" title="Enhanced CV Preview" style="width: 100%; height: 100%; border: none;"></iframe>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    <?php } ?>

</div>

<script src="js/cv-enhancer.js"></script>

<?php include 'includes/footer.php'; ?>
