/**
 * CollegeConnect V2 - CV Enhancer Frontend Controller
 */

document.addEventListener('DOMContentLoaded', () => {
    const resumeSelect = document.getElementById('resumeSelect');
    const analysisSelect = document.getElementById('analysisSelect');
    const jdText = document.getElementById('jdText');
    const generateBtn = document.getElementById('generateBtn');

    const enhancementsContainer = document.getElementById('enhancementsContainer');
    const suggestionsList = document.getElementById('suggestionsList');
    const unsupportedContainer = document.getElementById('unsupportedContainer');
    const baselineScoreDisplay = document.getElementById('baselineScoreDisplay');

    const compileBtn = document.getElementById('compileBtn');
    const comparisonContainer = document.getElementById('comparisonContainer');

    let currentResumeId = 0;
    let currentAnalysisId = 0;
    let currentStructuredResume = null;
    let currentSuggestions = [];

    const quickUploadArea = document.getElementById('quickUploadArea');
    const quickResumeFile = document.getElementById('quickResumeFile');
    const quickFileBadge = document.getElementById('quickFileBadge');
    const quickFileName = document.getElementById('quickFileName');
    const quickRemoveFile = document.getElementById('quickRemoveFile');

    // Quick upload & Drag-and-Drop handler
    if (quickUploadArea && quickResumeFile) {

        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            quickUploadArea.addEventListener(eventName, preventDefaults, false);
            document.body.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            quickUploadArea.addEventListener(eventName, () => {
                quickUploadArea.classList.add('bg-primary-subtle', 'border-primary');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            quickUploadArea.addEventListener(eventName, () => {
                quickUploadArea.classList.remove('bg-primary-subtle', 'border-primary');
            }, false);
        });

        quickUploadArea.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files && files.length > 0) {
                quickResumeFile.files = files;
                handleFileUpload(files[0]);
            }
        });

        quickResumeFile.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                handleFileUpload(file);
            }
        });

        function handleFileUpload(file) {
            const formData = new FormData();
            formData.append('resume_file', file);

            quickUploadArea.classList.add('opacity-50');

            fetch('backend/resume/upload_resume.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                quickUploadArea.classList.remove('opacity-50');
                if (!data.success) {
                    alert('Upload Error: ' + data.message);
                    return;
                }

                currentResumeId = data.resume_id;
                quickFileName.textContent = data.file_name;
                quickFileBadge.classList.remove('d-none');

                // Refresh dropdown lists and auto-select new resume
                loadUserData(data.resume_id);
            })
            .catch(err => {
                quickUploadArea.classList.remove('opacity-50');
                alert('Connection error during upload.');
            });
        }
    }

    if (quickRemoveFile) {
        quickRemoveFile.addEventListener('click', (e) => {
            e.stopPropagation();
            quickResumeFile.value = '';
            quickFileBadge.classList.add('d-none');
            currentResumeId = 0;
            if (resumeSelect) resumeSelect.value = '';
        });
    }

    // Load user resumes and analyses on page init
    loadUserData();

    function loadUserData(selectResumeId = 0) {
        fetch('backend/cv/get_enhancement.php')
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;

                if (resumeSelect) {
                    resumeSelect.innerHTML = '';
                    if (data.resumes && data.resumes.length > 0) {
                        const defaultOpt = document.createElement('option');
                        defaultOpt.value = '';
                        defaultOpt.textContent = '-- Select Uploaded Resume --';
                        resumeSelect.appendChild(defaultOpt);

                        data.resumes.forEach(r => {
                            const opt = document.createElement('option');
                            opt.value = r.id;
                            const dateStr = r.created_at || '';
                            opt.textContent = dateStr ? `${r.file_name} — ${dateStr}` : r.file_name;
                            resumeSelect.appendChild(opt);
                        });

                        if (selectResumeId > 0) {
                            resumeSelect.value = selectResumeId;
                        }
                    } else {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = '-- No Uploaded Resumes (Upload new above) --';
                        resumeSelect.appendChild(opt);
                    }
                }

                if (analysisSelect) {
                    analysisSelect.innerHTML = '';
                    if (data.analyses && data.analyses.length > 0) {
                        const defaultOpt = document.createElement('option');
                        defaultOpt.value = '';
                        defaultOpt.textContent = '-- Optional Past Analysis --';
                        analysisSelect.appendChild(defaultOpt);

                        data.analyses.forEach(a => {
                            const opt = document.createElement('option');
                            opt.value = a.id;
                            opt.dataset.resumeId = a.resume_id;
                            const dateSuffix = a.created_at ? ` — ${a.created_at}` : '';
                            opt.textContent = `Analysis #${a.id} — ${a.jd_title} — ATS: ${a.ats_score}%${dateSuffix}`;
                            analysisSelect.appendChild(opt);
                        });
                    } else {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = '-- No Past ATS Analysis Found --';
                        analysisSelect.appendChild(opt);
                    }
                }
            })
            .catch(err => {
                console.error(err);
                // #region agent log
                fetch('http://127.0.0.1:7382/ingest/c58ac123-1e8b-46ec-8db8-a73938c5fd2c',{method:'POST',headers:{'Content-Type':'application/json','X-Debug-Session-Id':'2f46e0'},body:JSON.stringify({sessionId:'2f46e0',location:'cv-enhancer.js:loadUserData',message:'Failed to load dropdown data',data:{error:String(err)},timestamp:Date.now(),hypothesisId:'E'})}).catch(()=>{});
                // #endregion
            });
    }

    if (analysisSelect) {
        analysisSelect.addEventListener('change', () => {
            const selectedOpt = analysisSelect.options[analysisSelect.selectedIndex];
            if (selectedOpt && selectedOpt.dataset.resumeId) {
                resumeSelect.value = selectedOpt.dataset.resumeId;
            }
        });
    }

    // Step 1: Generate AI Enhancements
    if (generateBtn) {
        generateBtn.addEventListener('click', () => {
            currentResumeId = parseInt(resumeSelect.value) || 0;
            currentAnalysisId = parseInt(analysisSelect.value) || 0;
            const jd = jdText.value.trim();

            if (currentResumeId <= 0) {
                alert('Please select a resume to enhance.');
                return;
            }

            if (!jd && currentAnalysisId <= 0) {
                alert('Please provide a target job description or select a past ATS analysis.');
                return;
            }

            setBtnLoading(generateBtn, true, 'Generating AI Enhancements...');

            fetch('backend/cv/generate_suggestions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    resume_id: currentResumeId,
                    analysis_id: currentAnalysisId,
                    jd_text: jd
                })
            })
            .then(res => res.json())
            .then(data => {
                setBtnLoading(generateBtn, false, '✨ Generate AI Enhancements');

                if (!data.success) {
                    alert('Error: ' + data.message);
                    return;
                }

                currentStructuredResume = data.structured_resume;
                currentSuggestions = data.suggestions;
                currentAnalysisId = data.analysis_id || currentAnalysisId;

                // #region agent log
                fetch('http://127.0.0.1:7382/ingest/c58ac123-1e8b-46ec-8db8-a73938c5fd2c',{method:'POST',headers:{'Content-Type':'application/json','X-Debug-Session-Id':'2f46e0'},body:JSON.stringify({sessionId:'2f46e0',location:'cv-enhancer.js:generate',message:'Suggestions received',data:{count:(data.suggestions||[]).length,resume_id:data.resume_id,analysis_id:data.analysis_id},timestamp:Date.now(),hypothesisId:'D'})}).catch(()=>{});
                // #endregion

                // Render baseline ATS score
                if (data.ats_analysis && baselineScoreDisplay) {
                    baselineScoreDisplay.textContent = Math.round(data.ats_analysis.ats_score || 0) + '%';
                }

                renderSuggestions(data.suggestions);
                renderUnsupportedSkills(data.unsupported_skills);

                enhancementsContainer.classList.remove('d-none');
                enhancementsContainer.scrollIntoView({ behavior: 'smooth' });
            })
            .catch(err => {
                console.error('AI Enhancement Error:', err);
                setBtnLoading(generateBtn, false, '✨ Generate AI Enhancements');
                alert('Error generating enhancements: ' + (err.message || 'Connection failed. Please check network/service status.'));
            });
        });
    }

    function renderSuggestions(suggestions) {
        suggestionsList.innerHTML = '';

        if (!suggestions || suggestions.length === 0) {
            suggestionsList.innerHTML = `
                <div class="alert alert-success rounded-3 p-3">
                    🎉 Excellent work! No wording changes are necessary based on the current resume evidence. You can proceed to generate your enhanced Jake's Resume PDF.
                </div>
            `;
            return;
        }

        suggestions.forEach(s => {
            const card = document.createElement('div');
            card.className = 'card border-0 shadow-sm rounded-4 mb-3 p-4 bg-white';
            card.id = `sug-card-${s.id}`;

            let statusBadge = '<span class="badge bg-success">SUPPORTED</span>';
            if (s.evidence_status === 'PARTIALLY_SUPPORTED') {
                statusBadge = '<span class="badge bg-warning text-dark">PARTIALLY SUPPORTED</span>';
            } else if (s.evidence_status === 'UNSUPPORTED') {
                statusBadge = '<span class="badge bg-danger">UNSUPPORTED</span>';
            }

            let actionButtons = `
                <div class="d-flex gap-2 mt-3" id="sug-actions-${s.id}">
                    <button type="button" class="btn btn-sm btn-success rounded-pill px-3 accept-btn" data-id="${s.id}">
                        ✓ Accept
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 edit-btn" data-id="${s.id}">
                        ✏️ Edit
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 reject-btn" data-id="${s.id}">
                        ✗ Reject
                    </button>
                </div>
            `;

            if (s.evidence_status === 'UNSUPPORTED') {
                actionButtons = `
                    <div class="alert alert-warning small rounded-3 mt-3 mb-0">
                        ⚠️ <strong>Anti-Fabrication Policy:</strong> This suggestion contains claims lacking evidence in your original resume and cannot be auto-accepted.
                    </div>
                `;
            }

            card.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge bg-secondary-subtle text-dark px-3 py-1 rounded-pill text-uppercase fw-semibold small">
                        Section: ${s.section} ${s.target_name ? `— ${escapeHtml(s.target_name)}` : ''}
                    </span>
                    ${statusBadge}
                </div>

                <div class="mb-2">
                    <small class="text-muted fw-bold d-block">Original Text:</small>
                    <div class="p-2 bg-light rounded-3 text-muted border text-decoration-line-through small">${escapeHtml(s.original_text)}</div>
                </div>

                <div class="mb-2">
                    <small class="text-success fw-bold d-block">AI Suggested Enhancement:</small>
                    <div id="sug-text-${s.id}" class="p-2 bg-success-subtle text-success border border-success-subtle rounded-3 fw-medium small">${escapeHtml(s.suggested_text)}</div>
                </div>

                <small class="text-muted d-block mb-1"><strong>Reason:</strong> ${escapeHtml(s.reason)}</small>
                ${(() => {
                    let evArr = [];
                    if (Array.isArray(s.evidence)) {
                        evArr = s.evidence;
                    } else if (typeof s.evidence === 'string' && s.evidence.trim() !== '') {
                        try {
                            const p = JSON.parse(s.evidence);
                            if (Array.isArray(p)) evArr = p;
                            else evArr = [s.evidence];
                        } catch (e) {
                            evArr = [s.evidence];
                        }
                    }
                    return evArr.length ? `<small class="text-muted d-block mb-1"><strong>Evidence Verified:</strong> ${escapeHtml(evArr.join(', '))}</small>` : '';
                })()}
                <small class="text-muted d-block mb-2"><strong>Evidence Status:</strong> ${s.evidence_status || 'SUPPORTED'}</small>
                ${actionButtons}
            `;

            suggestionsList.appendChild(card);
        });

        attachSuggestionEvents();
    }

    function renderUnsupportedSkills(unsupported) {
        unsupportedContainer.innerHTML = '';

        if (!unsupported || typeof unsupported !== 'object') {
            unsupportedContainer.innerHTML = '<p class="text-muted small">No missing JD requirements detected.</p>';
            return;
        }

        const categoryTitles = {
            target_role: { title: '🎯 Target Role Alignment', icon: '🎯' },
            languages: { title: '💻 Programming Languages', icon: '💻' },
            frameworks: { title: '⚡ Frameworks & Libraries', icon: '⚡' },
            databases: { title: '🗄️ Databases & Storage', icon: '🗄️' },
            cloud: { title: '☁️ Cloud Platforms', icon: '☁️' },
            devops: { title: '🛠️ DevOps & Infrastructure', icon: '🛠️' },
            architecture: { title: '🏛️ Architecture & System Concepts', icon: '🏛️' },
            other_technical: { title: '🔧 Other Technical Requirements', icon: '🔧' }
        };

        let hasAnyGap = false;

        Object.keys(categoryTitles).forEach(catKey => {
            const items = unsupported[catKey] || [];
            if (items.length === 0) return;

            hasAnyGap = true;
            const meta = categoryTitles[catKey];

            const sectionBox = document.createElement('div');
            sectionBox.className = 'mb-4';

            let itemsHtml = '';
            items.forEach(u => {
                const label = u.title || u.skill || '';
                const rec = u.recommendation || '';
                itemsHtml += `
                    <div class="p-3 bg-light border rounded-3 mb-2 d-flex align-items-center justify-content-between">
                        <div>
                            <strong class="text-dark">${escapeHtml(label)}</strong>
                            <div class="small text-muted">${escapeHtml(rec)}</div>
                        </div>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill small">
                            Not Found in Resume
                        </span>
                    </div>
                `;
            });

            sectionBox.innerHTML = `
                <h6 class="fw-bold text-secondary mb-2">${meta.title} (${items.length})</h6>
                ${itemsHtml}
            `;

            unsupportedContainer.appendChild(sectionBox);
        });

        if (!hasAnyGap) {
            unsupportedContainer.innerHTML = '<div class="alert alert-success rounded-3 small mb-0">🎉 Excellent! Your resume covers all technical requirements specified in the target job description.</div>';
        }
    }

    function attachSuggestionEvents() {
        document.querySelectorAll('.accept-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.id;
                sendSuggestionAction(id, 'accept', null);
            });
        });

        document.querySelectorAll('.reject-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.id;
                sendSuggestionAction(id, 'reject', null);
            });
        });

        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.id;
                const sugDiv = document.getElementById(`sug-text-${id}`);
                const currentText = sugDiv ? sugDiv.textContent : '';

                const newText = prompt('Edit your enhanced wording:', currentText);
                if (newText && newText.trim() !== '') {
                    sendSuggestionAction(id, 'edit', newText.trim());
                }
            });
        });
    }


    function sendSuggestionAction(suggestionId, action, editedText) {
        fetch('backend/cv/save_suggestion.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                suggestion_id: suggestionId,
                action: action,
                edited_text: editedText
            })
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                alert('Error: ' + data.message);
                return;
            }

            const actionsDiv = document.getElementById(`sug-actions-${suggestionId}`);
            if (actionsDiv) {
                if (action === 'accept') {
                    actionsDiv.innerHTML = '<span class="badge bg-success px-3 py-2 rounded-pill">✓ Accepted</span>';
                } else if (action === 'reject') {
                    actionsDiv.innerHTML = '<span class="badge bg-secondary px-3 py-2 rounded-pill">✗ Rejected</span>';
                } else if (action === 'edit') {
                    document.getElementById(`sug-text-${suggestionId}`).textContent = editedText;
                    actionsDiv.innerHTML = '<span class="badge bg-info text-dark px-3 py-2 rounded-pill">✏️ User Edited & Approved</span>';
                }
            }
        })
        .catch(err => alert('Failed to save suggestion action.'));
    }

    // Step 2: Compile Enhanced CV PDF & Run ATS Re-analysis
    if (compileBtn) {
        compileBtn.addEventListener('click', () => {
            const jd = jdText.value.trim();

            setBtnLoading(compileBtn, true, 'Compiling Jake\'s Resume PDF & Running ATS Re-Analysis...');

            fetch('backend/cv/compile_cv.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    resume_id: currentResumeId,
                    analysis_id: currentAnalysisId,
                    jd_text: jd,
                    structured_resume: currentStructuredResume
                })
            })
            .then(res => res.json())
            .then(data => {
                setBtnLoading(compileBtn, false, '📄 Generate Enhanced CV (Jake\'s Resume LaTeX)');

                if (!data.success) {
                    alert('Error: ' + data.message);
                    return;
                }

                renderComparisonDashboard(data);
                comparisonContainer.classList.remove('d-none');
                comparisonContainer.scrollIntoView({ behavior: 'smooth' });
            })
            .catch(err => {
                setBtnLoading(compileBtn, false, '📄 Generate Enhanced CV (Jake\'s Resume LaTeX)');
                alert('Connection error while compiling PDF.');
            });
        });
    }

    function renderComparisonDashboard(data) {
        document.getElementById('beforeScore').textContent = Math.round(data.before_ats_score) + '%';
        document.getElementById('afterScore').textContent = Math.round(data.after_ats_score) + '%';

        const deltaElem = document.getElementById('scoreDelta');
        const delta = data.score_delta;
        if (delta >= 0) {
            deltaElem.className = 'badge bg-success fs-6 px-3 py-2 rounded-pill';
            deltaElem.textContent = `+${delta} Points Improvement`;
        } else {
            deltaElem.className = 'badge bg-danger fs-6 px-3 py-2 rounded-pill';
            deltaElem.textContent = `${delta} Points`;
        }

        // Breakdown bars
        const after = data.after_ats || {};
        const setBar = (valId, barId, score) => {
            const rounded = Math.round(score || 0);
            document.getElementById(valId).textContent = rounded + '%';
            document.getElementById(barId).style.width = rounded + '%';
        };

        setBar('valCompTech', 'barCompTech', after.skill_match_score);
        setBar('valCompKw', 'barCompKw', after.keyword_match_score);
        setBar('valCompSim', 'barCompSim', after.jd_similarity_score);
        setBar('valCompStruct', 'barCompStruct', after.structure_score);
        setBar('valCompExp', 'barCompExp', after.experience_score);

        // Preview & Download URLs
        const previewIframe = document.getElementById('pdfPreviewFrame');
        const downloadLink = document.getElementById('downloadPdfBtn');
        const openNewTabBtn = document.getElementById('openNewTabBtn');

        if (previewIframe) {
            previewIframe.src = `backend/cv/preview_cv.php?id=${data.enhanced_id}`;
        }
        if (downloadLink) {
            downloadLink.href = `backend/cv/download_cv.php?id=${data.enhanced_id}`;
        }
        if (openNewTabBtn) {
            openNewTabBtn.href = `backend/cv/preview_cv.php?id=${data.enhanced_id}`;
        }
    }

    function setBtnLoading(btn, isLoading, defaultText) {
        if (isLoading) {
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status"></span> Processing...`;
        } else {
            btn.disabled = false;
            btn.innerHTML = defaultText;
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, "&amp;")
                  .replace(/</g, "&lt;")
                  .replace(/>/g, "&gt;")
                  .replace(/"/g, "&quot;")
                  .replace(/'/g, "&#039;");
    }
});
