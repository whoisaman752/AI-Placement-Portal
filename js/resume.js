/**
 * CollegeConnect V2.0 - AI Resume ATS Analyzer Frontend Script
 */

document.addEventListener('DOMContentLoaded', () => {
    const resumeForm = document.getElementById('atsResumeForm');
    const resumeFileInput = document.getElementById('resumeFile');
    const dragDropArea = document.getElementById('dragDropArea');
    const selectedFileBadge = document.getElementById('selectedFileBadge');
    const fileNameDisplay = document.getElementById('fileNameDisplay');
    const removeFileBtn = document.getElementById('removeFileBtn');

    const jdTitleInput = document.getElementById('jdTitle');
    const jdTextInput = document.getElementById('jdText');

    const analyzeBtn = document.getElementById('analyzeBtn');
    const btnSpinner = document.getElementById('btnSpinner');
    const btnText = document.getElementById('btnText');

    const alertContainer = document.getElementById('alertContainer');
    const resultsContainer = document.getElementById('resultsContainer');

    let currentUploadedResumeId = null;

    // Drag and Drop Interactivity
    if (dragDropArea && resumeFileInput) {
        ['dragenter', 'dragover'].forEach(eventName => {
            dragDropArea.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dragDropArea.classList.add('drag-active');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dragDropArea.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dragDropArea.classList.remove('drag-active');
            }, false);
        });

        dragDropArea.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files && files.length > 0) {
                resumeFileInput.files = files;
                handleFileSelect(files[0]);
            }
        });

        resumeFileInput.addEventListener('change', (e) => {
            if (e.target.files && e.target.files.length > 0) {
                handleFileSelect(e.target.files[0]);
            }
        });
    }

    if (removeFileBtn) {
        removeFileBtn.addEventListener('click', () => {
            resumeFileInput.value = '';
            currentUploadedResumeId = null;
            selectedFileBadge.classList.add('d-none');
            dragDropArea.classList.remove('d-none');
        });
    }

    function handleFileSelect(file) {
        const allowedExts = ['pdf', 'docx'];
        const ext = file.name.split('.').pop().toLowerCase();

        if (!allowedExts.includes(ext)) {
            showAlert('danger', 'Invalid file format. Please upload a PDF or DOCX file.');
            resumeFileInput.value = '';
            return;
        }

        if (file.size > 10 * 1024 * 1024) {
            showAlert('danger', 'File size exceeds maximum allowed 10MB limit.');
            resumeFileInput.value = '';
            return;
        }

        fileNameDisplay.textContent = `${file.name} (${(file.size / (1024 * 1024)).toFixed(2)} MB)`;
        selectedFileBadge.classList.remove('d-none');
        dragDropArea.classList.add('d-none');
        hideAlert();
    }

    // Form Submit Handler
    if (resumeForm) {
        resumeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            hideAlert();

            const jdText = jdTextInput.value.trim();
            const jdTitle = jdTitleInput.value.trim() || 'Target Position';

            if (!resumeFileInput.files || resumeFileInput.files.length === 0) {
                if (!currentUploadedResumeId) {
                    showAlert('warning', 'Please select a PDF or DOCX resume file to analyze.');
                    return;
                }
            }

            if (!jdText || jdText.length < 20) {
                showAlert('warning', 'Please paste a complete target Job Description (at least 20 characters).');
                return;
            }

            setLoadingState(true);

            try {
                // Step 1: Upload Resume if not already uploaded
                let resumeId = currentUploadedResumeId;

                if (!resumeId) {
                    const formData = new FormData();
                    formData.append('resume_file', resumeFileInput.files[0]);

                    const uploadRes = await fetch('backend/resume/upload_resume.php', {
                        method: 'POST',
                        body: formData
                    });

                    const uploadData = await uploadRes.json();

                    if (!uploadData.success) {
                        showAlert('danger', uploadData.message || 'Failed to upload resume file.');
                        setLoadingState(false);
                        return;
                    }

                    resumeId = uploadData.resume_id;
                    currentUploadedResumeId = resumeId;
                }

                // Step 2: Analyze Resume against Job Description
                const analyzeRes = await fetch('backend/resume/analyze_resume.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        resume_id: resumeId,
                        jd_title: jdTitle,
                        jd_text: jdText
                    })
                });

                const analyzeData = await analyzeRes.json();

                if (!analyzeData.success) {
                    showAlert('danger', analyzeData.message || 'ATS Analysis failed.');
                    setLoadingState(false);
                    return;
                }

                // Step 3: Render Interactive ATS Dashboard Results
                renderATSResults(analyzeData);
                showAlert('success', 'ATS Analysis completed successfully!');

            } catch (err) {
                console.error('ATS Analysis Error:', err);
                showAlert('danger', 'An unexpected error occurred while communicating with the server. Please try again.');
            } finally {
                setLoadingState(false);
            }
        });
    }

    function renderATSResults(data) {
        resultsContainer.classList.remove('d-none');
        resultsContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });

        // Score colors logic
        const atsScore = data.ats_score || 0;
        let scoreBadgeClass = 'bg-danger';
        if (atsScore >= 75) scoreBadgeClass = 'bg-success';
        else if (atsScore >= 50) scoreBadgeClass = 'bg-warning text-dark';

        // Overall Score Gauge
        document.getElementById('resAtsScore').textContent = atsScore;
        const atsBadge = document.getElementById('atsScoreBadge');
        if (atsBadge) {
            atsBadge.className = `badge ${scoreBadgeClass} px-3 py-2 fs-6 rounded-pill`;
            atsBadge.textContent = atsScore >= 75 ? 'Strong Match' : (atsScore >= 50 ? 'Moderate Match' : 'Needs Work');
        }

        // Score Breakdown Bars
        updateProgressBar('barSkillMatch', 'valSkillMatch', data.skill_match_score || 0);
        updateProgressBar('barKeywordMatch', 'valKeywordMatch', data.keyword_match_score || 0);
        updateProgressBar('barJdSimilarity', 'valJdSimilarity', data.jd_similarity_score || 0);
        updateProgressBar('barStructure', 'valStructure', data.structure_score || 0);

        // Matched vs Missing Skills
        renderBadges('matchedSkillsContainer', data.matched_skills || [], 'bg-success-subtle text-success border border-success-subtle', '✓');
        renderBadges('missingSkillsContainer', data.missing_skills || [], 'bg-danger-subtle text-danger border border-danger-subtle', '✗');

        // Matched vs Missing Keywords
        renderBadges('matchedKeywordsContainer', data.matched_keywords || [], 'bg-primary-subtle text-primary border border-primary-subtle', '✓');
        renderBadges('missingKeywordsContainer', data.missing_keywords || [], 'bg-secondary-subtle text-secondary border border-secondary-subtle', '•');

        // Improvement Suggestions
        const suggContainer = document.getElementById('suggestionsContainer');
        if (suggContainer) {
            suggContainer.innerHTML = '';
            const suggestions = data.suggestions || [];
            if (suggestions.length === 0) {
                suggContainer.innerHTML = '<div class="alert alert-success">Your resume aligns excellently with this Job Description!</div>';
            } else {
                suggestions.forEach((sugg, idx) => {
                    const card = document.createElement('div');
                    card.className = 'p-3 rounded-3 mb-2 bg-light border-start border-4 border-warning d-flex gap-3 align-items-start';
                    card.innerHTML = `
                        <div class="fs-4 text-warning">💡</div>
                        <div>
                            <strong>Recommendation ${idx + 1}</strong>
                            <p class="mb-0 text-muted small">${escapeHtml(sugg)}</p>
                        </div>
                    `;
                    suggContainer.appendChild(card);
                });
            }
        }
    }

    function updateProgressBar(barId, valId, score) {
        const bar = document.getElementById(barId);
        const val = document.getElementById(valId);
        if (bar && val) {
            val.textContent = `${score}%`;
            bar.style.width = `${score}%`;
            bar.className = 'progress-bar progress-bar-striped progress-bar-animated ';

            if (score >= 75) bar.classList.add('bg-success');
            else if (score >= 50) bar.classList.add('bg-warning');
            else bar.classList.add('bg-danger');
        }
    }

    function renderBadges(containerId, items, badgeClass, prefix) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';

        if (!items || items.length === 0) {
            container.innerHTML = '<span class="text-muted small">None identified</span>';
            return;
        }

        items.forEach(item => {
            const badge = document.createElement('span');
            badge.className = `badge ${badgeClass} p-2 me-1 mb-2 fw-normal`;
            badge.textContent = `${prefix} ${item}`;
            container.appendChild(badge);
        });
    }

    function setLoadingState(isLoading) {
        if (isLoading) {
            analyzeBtn.disabled = true;
            btnSpinner.classList.remove('d-none');
            btnText.textContent = 'Analyzing Resume with ATS Engine...';
        } else {
            analyzeBtn.disabled = false;
            btnSpinner.classList.add('d-none');
            btnText.textContent = '🔍 Analyze Resume with ATS';
        }
    }

    function showAlert(type, msg) {
        if (!alertContainer) return;
        alertContainer.className = `alert alert-${type} alert-dismissible fade show`;
        alertContainer.innerHTML = `
            ${escapeHtml(msg)}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;
        alertContainer.classList.remove('d-none');
    }

    function hideAlert() {
        if (alertContainer) {
            alertContainer.classList.add('d-none');
        }
    }

    function escapeHtml(str) {
        return str.replace(/[&<>'"]/g, 
            tag => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[tag] || tag)
        );
    }
});
