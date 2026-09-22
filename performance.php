<?php
/**
 * performance.php
 * Phase 5 — Stage 5.5
 *
 * Student-facing performance dashboard.
 * Shows assessment statistics and attempt history for the logged-in student.
 * Data is loaded via fetch() from backend/assessment/get_performance.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth guard — redirect unauthenticated visitors to login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$pageTitle  = 'Performance — CollegeConnect';
$activePage = 'performance';
$extraCss   = 'assessment/assessment.css';

include 'includes/header.php';
?>

<!-- ── Hero ──────────────────────────────────────────────────────── -->
<section class="assessment-hero">
    <div class="container position-relative z-1">
        <div class="row align-items-center">
            <div class="col-lg-8 text-center text-lg-start">
                <span class="badge-pill mb-3">ASSESSMENT HISTORY</span>
                <h1 class="mb-3">Your Performance</h1>
                <p class="lead mb-0">
                    Track your mock test progress and build your assessment history.
                </p>
            </div>
        </div>
    </div>
</section>

<!-- ── Main content ───────────────────────────────────────────────── -->
<main class="py-5" style="background: #f8fafc; min-height: 60vh;">
    <div class="container">

        <!-- Loading state -->
        <div id="perf-loading" class="text-center py-5">
            <div class="perf-spinner mx-auto"></div>
            <p class="text-muted mt-3 mb-0">Loading your performance data…</p>
        </div>

        <!-- Error state -->
        <div id="perf-error" class="d-none">
            <div class="perf-state-box text-center py-5">
                <div class="perf-state-icon">⚠️</div>
                <h4 class="mt-3 mb-2">Unable to load performance data.</h4>
                <p class="text-muted mb-4">Please check your connection and try again.</p>
                <button id="perf-retry-btn"
                        class="btn btn-outline-secondary"
                        onclick="loadPerformance()">
                    Retry
                </button>
            </div>
        </div>

        <!-- Empty state -->
        <div id="perf-empty" class="d-none">
            <div class="perf-state-box text-center py-5">
                <div class="perf-state-icon">📊</div>
                <h4 class="mt-3 mb-2">No completed assessments yet.</h4>
                <p class="text-muted mb-4">
                    Take your first mock test to start building your performance history.
                </p>
                <a href="mock-tests.php" class="btn-perf-cta">
                    Take a Mock Test <span class="btn-arrow">→</span>
                </a>
            </div>
        </div>

        <!-- Stats + History (shown when data exists) -->
        <div id="perf-dashboard" class="d-none">

            <!-- Stat cards row -->
            <div class="row g-4 mb-5" id="perf-stat-cards">
                <!-- Populated by JS -->
            </div>

            <!-- Attempts table card -->
            <div class="perf-table-card">
                <div class="perf-table-header">
                    <h5 class="mb-0 fw-bold" style="color:#1e293b;">
                        Recent Assessment Attempts
                    </h5>
                    <span class="text-muted small" id="perf-count-label"></span>
                </div>

                <div class="table-responsive">
                    <table class="table perf-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Test</th>
                                <th>Category</th>
                                <th>Score</th>
                                <th>Correct / Total</th>
                                <th>Time Taken</th>
                                <th>Result</th>
                                <th>Date</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="perf-attempts-body">
                        </tbody>
                    </table>
                </div>
            </div>

        </div><!-- /perf-dashboard -->

    </div>
</main>

<!-- ── Page script ────────────────────────────────────────────────── -->
<script>
(function () {
    'use strict';

    // ── Element refs ──────────────────────────────────────────────
    const panels = {
        loading   : document.getElementById('perf-loading'),
        error     : document.getElementById('perf-error'),
        empty     : document.getElementById('perf-empty'),
        dashboard : document.getElementById('perf-dashboard'),
    };

    const statCardsEl  = document.getElementById('perf-stat-cards');
    const attBodyEl    = document.getElementById('perf-attempts-body');
    const countLabelEl = document.getElementById('perf-count-label');

    // ── Show a single panel, hide the rest ───────────────────────
    function show(name) {
        Object.keys(panels).forEach(function (k) {
            panels[k].classList.toggle('d-none', k !== name);
        });
    }

    // ── HTML-escape helper ────────────────────────────────────────
    function esc(str) {
        const d = document.createElement('div');
        d.textContent = String(str == null ? '' : str);
        return d.innerHTML;
    }

    // ── Format submitted_at date ──────────────────────────────────
    function fmtDate(iso) {
        if (!iso) return '—';
        const d = new Date(iso.replace(' ', 'T'));
        return d.toLocaleDateString('en-GB', {
            day: 'numeric', month: 'short', year: 'numeric'
        });
    }

    // ── Render statistics cards ───────────────────────────────────
    function renderStats(stats) {
        const cards = [
            {
                icon  : '📝',
                value : stats.total_attempts,
                label : 'Total Attempts',
                mod   : 'indigo',
            },
            {
                icon  : '📈',
                value : (stats.average_score !== null)
                            ? Math.round(stats.average_score) + '%'
                            : '—',
                label : 'Average Score',
                mod   : 'teal',
                bar   : stats.average_score,   // optional progress bar value
            },
            {
                icon  : '✅',
                value : stats.passed,
                label : 'Tests Passed',
                mod   : 'green',
            },
        ];

        statCardsEl.innerHTML = cards.map(function (c) {
            const barHtml = (c.bar !== null && c.bar !== undefined)
                ? `<div class="perf-score-bar-wrap mt-2" aria-hidden="true">
                       <div class="perf-score-bar"
                            style="width:${Math.min(100, Math.round(c.bar))}%">
                       </div>
                   </div>`
                : '';

            return `<div class="col-sm-6 col-lg-4">
                        <div class="perf-stat-card perf-stat-${esc(c.mod)}">
                            <div class="perf-stat-icon">${c.icon}</div>
                            <div class="perf-stat-value">${esc(c.value)}</div>
                            <div class="perf-stat-label">${esc(c.label)}</div>
                            ${barHtml}
                        </div>
                    </div>`;
        }).join('');
    }

    // ── Render attempts table ─────────────────────────────────────
    function renderAttempts(attempts) {
        const n = attempts.length;
        countLabelEl.textContent = n === 20
            ? 'Showing most recent 20 attempts'
            : n + ' attempt' + (n !== 1 ? 's' : '');

        if (n === 0) {
            attBodyEl.innerHTML =
                '<tr><td colspan="8" class="text-center text-muted py-4">' +
                'No completed attempts found.</td></tr>';
            return;
        }

        attBodyEl.innerHTML = attempts.map(function (a) {
            const passedLabel = a.passed ? 'Passed' : 'Not Passed';
            const badgeCls    = a.passed ? 'perf-badge-pass' : 'perf-badge-fail';
            const scoreCls    = a.passed ? 'perf-score-pass' : 'perf-score-fail';
            const catCls      = String(a.category).toLowerCase().replace(/[^a-z]/g, '');

            return `<tr>
                <td class="perf-test-name">${esc(a.test_title)}</td>
                <td><span class="cat-badge ${esc(catCls)}">${esc(a.category)}</span></td>
                <td><span class="perf-score-val ${esc(scoreCls)}">${Math.round(a.score)}%</span></td>
                <td class="text-muted">${a.correct_count} / ${a.total_questions}</td>
                <td class="text-muted">⏱ ${esc(a.time_taken_fmt)}</td>
                <td><span class="perf-badge ${esc(badgeCls)}">${passedLabel}</span></td>
                <td class="text-muted small perf-date">${fmtDate(a.submitted_at)}</td>
                <td class="text-end">
                    <a href="assessment/test-results.php?session_id=${parseInt(a.session_id, 10)}"
                       class="btn-view-result"
                       aria-label="View result for ${esc(a.test_title)}">
                        View Result
                    </a>
                </td>
            </tr>`;
        }).join('');
    }

    // ── Main fetch function (exposed for retry button) ────────────
    window.loadPerformance = function () {
        show('loading');

        fetch('backend/assessment/get_performance.php', {
            credentials: 'same-origin'
        })
        .then(function (res) {
            if (res.status === 401) {
                // Session expired — redirect to login
                window.location.href = 'login.php';
                return Promise.reject('auth');
            }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (data) {
            if (!data.success) throw new Error(data.message || 'API error');

            if (!data.statistics.has_data) {
                show('empty');
                return;
            }

            renderStats(data.statistics);
            renderAttempts(data.attempts);
            show('dashboard');
        })
        .catch(function (err) {
            if (err === 'auth') return;
            console.error('[Performance] Load error:', err);
            show('error');
        });
    };

    // ── Boot ──────────────────────────────────────────────────────
    loadPerformance();

})();
</script>

<?php include 'includes/footer.php'; ?>
