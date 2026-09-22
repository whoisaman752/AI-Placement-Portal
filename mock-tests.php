<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$pageTitle = 'Mock Tests - CollegeConnect';
$activePage = 'mock-tests';
$extraCss = 'assessment/assessment.css';

include 'includes/header.php';
?>

<!-- HERO SECTION -->
<section class="assessment-hero">
    <div class="container position-relative z-1">
        <div class="row align-items-center">
            <div class="col-lg-7 text-center text-lg-start">
                <span class="badge-pill mb-3">AI PROCTORED ASSESSMENTS</span>
                <h1 class="mb-3">Master Your Placement Tests</h1>
                <p class="lead mb-4">
                    Practice with industry-standard aptitude and technical assessments. 
                    Get instant feedback and AI-driven insights to improve your score.
                </p>
            </div>
            
            <div class="col-lg-5 mt-5 mt-lg-0">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="stat-pill text-center text-lg-start">
                            <div class="stat-number" id="total-tests-stat">-</div>
                            <div class="stat-label">Available Tests</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="stat-pill text-center text-lg-start">
                            <div class="stat-number" id="tests-completed-stat">-</div>
                            <div class="stat-label">Tests Completed</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FILTER BAR -->
<div class="assessment-filter-bar">
    <div class="container d-flex flex-wrap gap-2" id="category-filters">
        <button class="filter-btn active" data-filter="All">All Tests</button>
        <button class="filter-btn" data-filter="Aptitude">Aptitude</button>
        <button class="filter-btn" data-filter="Technical">Technical</button>
        <button class="filter-btn" data-filter="Mixed">Mixed</button>
    </div>
</div>

<!-- TESTS GRID -->
<section class="py-5 bg-light">
    <div class="container">
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="mb-0 fw-bold" style="color: #1e293b;">Recommended for You</h4>
        </div>

        <div class="row g-4" id="tests-grid">
            <!-- Loading Skeletons -->
            <?php for($i=0; $i<3; $i++): ?>
            <div class="col-md-6 col-lg-4 skeleton-container">
                <div class="skeleton-card">
                    <div class="skeleton-line w-40"></div>
                    <div class="skeleton-line w-80 h-20 mt-3"></div>
                    <div class="skeleton-line w-100 mt-2"></div>
                    <div class="skeleton-line w-60"></div>
                    <div class="skeleton-line w-100 h-40 mt-4"></div>
                </div>
            </div>
            <?php endfor; ?>
        </div>
        
    </div>
</section>

<!-- JS TEMPLATES -->
<template id="test-card-template">
    <div class="col-md-6 col-lg-4 test-item">
        <div class="test-card">
            <div class="test-card-header">
                <span class="cat-badge"></span>
                <h5 class="test-title"></h5>
                <p class="test-description"></p>
                <div class="meta-chips">
                    <span class="meta-chip">
                        <span class="chip-icon">⏱️</span>
                        <span class="duration"></span>
                    </span>
                    <span class="meta-chip">
                        <span class="chip-icon">📋</span>
                        <span class="questions-count"></span>
                    </span>
                    <span class="meta-chip">
                        <span class="chip-icon">🎯</span>
                        <span class="pass-mark"></span>
                    </span>
                </div>
            </div>
            <div class="test-card-body"></div>
            <div class="test-card-footer">
                <a class="btn-start-test clickable" href="#">
                    Start Test
                    <span class="btn-arrow">→</span>
                </a>
            </div>
        </div>
    </div>
</template>

<template id="empty-state-template">
    <div class="col-12">
        <div class="state-box">
            <span class="state-icon">📭</span>
            <h4>No Tests Found</h4>
            <p>There are currently no tests available in this category. Please check back later.</p>
        </div>
    </div>
</template>

<!-- PAGE SCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    
    let allTests = [];
    const grid = document.getElementById('tests-grid');
    const template = document.getElementById('test-card-template');
    const emptyTemplate = document.getElementById('empty-state-template');
    const filterBtns = document.querySelectorAll('.filter-btn');
    const statTotal     = document.getElementById('total-tests-stat');
    const statCompleted = document.getElementById('tests-completed-stat');

    // Fetch available tests
    fetch('backend/assessment/get_tests.php')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                allTests = data.tests;
                statTotal.textContent = allTests.length;
                renderTests(allTests);
            } else {
                showError(data.error || 'Failed to load tests.');
            }
        })
        .catch(err => {
            console.error('Error fetching tests:', err);
            showError('Network error while loading tests.');
        });

    // Fetch completed test count for the current student
    fetch('backend/assessment/get_performance.php', { credentials: 'same-origin' })
        .then(res => res.ok ? res.json() : null)
        .then(data => {
            if (data && data.success) {
                statCompleted.textContent = data.statistics.total_attempts;
            } else {
                statCompleted.textContent = '0';
            }
        })
        .catch(() => { statCompleted.textContent = '0'; });

    // Render tests to grid
    function renderTests(tests) {
        grid.innerHTML = ''; // Clear skeletons/existing

        if (tests.length === 0) {
            grid.appendChild(emptyTemplate.content.cloneNode(true));
            return;
        }

        tests.forEach(test => {
            const node = template.content.cloneNode(true);
            
            // Set category badge
            const badge = node.querySelector('.cat-badge');
            badge.textContent = test.category;
            const safeCat = test.category.toLowerCase().replace(/[^a-z]/g, '');
            badge.classList.add(safeCat || 'default');

            // Text content
            node.querySelector('.test-title').textContent = test.title;
            node.querySelector('.test-description').textContent = test.description;
            node.querySelector('.duration').textContent = test.duration_minutes + ' min';
            node.querySelector('.questions-count').textContent = test.total_questions + ' Qs';
            node.querySelector('.pass-mark').textContent = 'Pass ' + Math.round(test.pass_mark) + '%';

            // Filter integration
            node.querySelector('.test-item').dataset.category = test.category;

            // Stage 5.4: Wire up the Start Test link
            const startLink = node.querySelector('.btn-start-test');
            startLink.href = 'assessment/take-test.php?test_id=' + encodeURIComponent(test.id);

            grid.appendChild(node);
        });
    }

    function showError(msg) {
        grid.innerHTML = `
            <div class="col-12">
                <div class="alert alert-danger shadow-sm border-0 rounded-4 p-4 text-center">
                    <h5 class="mb-2">Oops! Something went wrong.</h5>
                    <p class="mb-0 text-muted">${msg}</p>
                </div>
            </div>`;
    }

    // Handle filtering
    filterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            // UI active state
            filterBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            // Filter logic
            const filterCat = btn.dataset.filter;
            if (filterCat === 'All') {
                renderTests(allTests);
            } else {
                const filtered = allTests.filter(t => t.category === filterCat);
                renderTests(filtered);
            }
        });
    });

});
</script>

<?php include 'includes/footer.php'; ?>
