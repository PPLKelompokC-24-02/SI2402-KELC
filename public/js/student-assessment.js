(() => {
    'use strict';

    const root = document.querySelector('[data-student-assessment]');
    const stateScript = document.getElementById('assessment-state');

    const dismissToast = (toast) => {
        if (!toast || !toast.isConnected) return;
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-8px)';
        setTimeout(() => toast.remove(), 200);
    };

    // Auto-dismiss any server-rendered flash toast after 4s
    document.querySelectorAll('[data-server-toast]').forEach((toast) => {
        setTimeout(() => dismissToast(toast), 4000);
    });

    if (!root || !stateScript) return;

    let state;
    try {
        state = JSON.parse(stateScript.textContent);
    } catch {
        return;
    }

    const questions = Array.isArray(state.questions) ? state.questions : [];
    if (!questions.length) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const upsertUrl = root.dataset.upsertUrl;
    const saveUrl = root.dataset.saveUrl;

    const answers = new Map();
    const savedSnapshot = new Map();
    Object.entries(state.answers || {}).forEach(([qId, optId]) => {
        const q = Number(qId);
        const o = Number(optId);
        if (q > 0 && o > 0) {
            answers.set(q, o);
            savedSnapshot.set(q, o);
        }
    });

    let currentIndex = Math.max(0, Math.min(questions.length - 1, Number(state.currentIndex) || 0));
    const failedSaves = new Map(); // questionId -> optionId
    const inFlightSelection = new Map(); // questionId -> optionId
    const questionVersion = new Map();
    let inFlightCount = 0;
    let isManualSaving = false;

    // Elements
    const form = root.querySelector('[data-assessment-form]');
    const questionCard = root.querySelector('[data-question-card]');
    const hiddenQuestionId = root.querySelector('[data-hidden-question-id]');
    const hiddenQuestionPos = root.querySelector('[data-hidden-question-pos]');
    const badgeEl = root.querySelector('[data-question-badge]');
    const codeEl = root.querySelector('[data-question-code]');
    const categoryEl = root.querySelector('[data-question-category]');
    const statementEl = root.querySelector('[data-question-statement]');
    const optionsListEl = root.querySelector('[data-options-list]');
    const positionEl = root.querySelector('[data-question-position]');
    const summaryEl = root.querySelector('[data-answered-summary]');
    const progressBarEl = root.querySelector('[data-progress-bar]');
    const progressFillEl = root.querySelector('[data-progress-fill]');
    const prevBtn = root.querySelector('[data-prev-btn]');
    const nextBtn = root.querySelector('[data-next-btn]');
    const saveDraftBtn = root.querySelector('[data-save-draft-btn]');
    const saveStatusEl = root.querySelector('[data-save-status]');
    const saveStatusTextEl = root.querySelector('[data-save-status-text]');
    const lastSavedEl = root.querySelector('[data-last-saved]');
    const retryBtn = root.querySelector('[data-retry-save]');
    const pillButtons = Array.from(root.querySelectorAll('[data-jump-index]'));

    const checkSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6" /></svg>';
    const errorSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 6 12 12M6 18 18 6" /></svg>';

    const getToastContainer = () => {
        let container = document.getElementById('sa-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'sa-toast-container';
            container.className = 'sa-toast-container';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('aria-atomic', 'true');
            document.body.appendChild(container);
        }
        return container;
    };

    const showToast = (message, type = 'success') => {
        const container = getToastContainer();
        // Avoid stacking duplicate manual save toasts
        container.querySelectorAll('.sa-toast').forEach((existing) => existing.remove());

        const toast = document.createElement('div');
        toast.className = `sa-toast sa-toast--${type}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        const iconWrap = document.createElement('span');
        iconWrap.className = 'sa-toast-icon';
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.innerHTML = type === 'error' ? errorSvg : checkSvg;

        const textWrap = document.createElement('span');
        textWrap.className = 'sa-toast-text';
        textWrap.textContent = message;

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'sa-toast-close';
        closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
        closeBtn.innerHTML = '&times;';
        closeBtn.addEventListener('click', () => dismissToast(toast));

        toast.append(iconWrap, textWrap, closeBtn);
        container.appendChild(toast);

        setTimeout(() => dismissToast(toast), 4000);
    };

    const setStatus = (mode, text) => {
        if (!saveStatusEl || !saveStatusTextEl) return;
        saveStatusEl.classList.remove('is-saving', 'is-saved', 'is-error');
        if (mode === 'saving') saveStatusEl.classList.add('is-saving');
        if (mode === 'saved') saveStatusEl.classList.add('is-saved');
        if (mode === 'error') saveStatusEl.classList.add('is-error');
        saveStatusTextEl.textContent = text;
        if (retryBtn) {
            retryBtn.hidden = mode !== 'error';
        }
    };

    const updateLastSaved = (label) => {
        if (!lastSavedEl || !label) return;
        lastSavedEl.textContent = `Terakhir disimpan: ${label}`;
    };

    const refreshProgress = () => {
        const total = questions.length;
        const answered = questions.reduce((count, q) => count + (answers.has(q.id) ? 1 : 0), 0);
        const percent = total > 0 ? Math.round((answered / total) * 100) : 0;

        if (positionEl) {
            positionEl.textContent = `Question ${currentIndex + 1} of ${total}`;
        }
        if (summaryEl) {
            summaryEl.textContent = `${answered} of ${total} answered (${percent}%)`;
        }
        if (progressFillEl) {
            progressFillEl.style.width = `${percent}%`;
        }
        if (progressBarEl) {
            progressBarEl.setAttribute('aria-valuenow', String(percent));
        }

        pillButtons.forEach((pill) => {
            const idx = Number(pill.dataset.jumpIndex);
            const q = questions[idx];
            if (!q) return;
            pill.classList.toggle('is-current', idx === currentIndex);
            pill.classList.toggle('is-answered', answers.has(q.id));
            if (idx === currentIndex) {
                pill.setAttribute('aria-current', 'step');
            } else {
                pill.removeAttribute('aria-current');
            }
        });
    };

    const buildOptionItem = (option, selectedOptionId) => {
        const isSelected = Number(option.id) === Number(selectedOptionId);

        const label = document.createElement('label');
        label.className = `sa-option-item${isSelected ? ' is-selected' : ''}`;

        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'assessment_option_id';
        input.value = String(option.id);
        input.className = 'sa-option-radio';
        input.checked = isSelected;

        const scale = document.createElement('span');
        scale.className = 'sa-option-scale';
        scale.setAttribute('aria-hidden', 'true');
        scale.textContent = String(option.value);

        const text = document.createElement('span');
        text.className = 'sa-option-label';
        text.textContent = option.label;

        const check = document.createElement('span');
        check.className = 'sa-option-check';
        check.setAttribute('aria-hidden', 'true');
        check.innerHTML = checkSvg;

        label.append(input, scale, text, check);
        return label;
    };

    const updateOptionSelectionStyles = (selectedOptionId) => {
        if (!optionsListEl) return;
        optionsListEl.querySelectorAll('.sa-option-item').forEach((item) => {
            const radio = item.querySelector('input[type="radio"]');
            const isSelected = radio && Number(radio.value) === Number(selectedOptionId);
            item.classList.toggle('is-selected', Boolean(isSelected));
            if (radio) radio.checked = Boolean(isSelected);
        });
    };

    const renderQuestion = (index, animate = false) => {
        currentIndex = Math.max(0, Math.min(questions.length - 1, index));
        const q = questions[currentIndex];
        if (!q) return;

        const applyContent = () => {
            if (hiddenQuestionId) hiddenQuestionId.value = String(q.id);
            if (hiddenQuestionPos) hiddenQuestionPos.value = String(currentIndex + 1);
            if (badgeEl) badgeEl.textContent = `Question ${currentIndex + 1}`;
            if (codeEl) codeEl.textContent = q.code;
            if (categoryEl) categoryEl.textContent = q.category;
            if (statementEl) statementEl.textContent = q.statement;

            const selectedOpt = answers.get(q.id) ?? null;
            if (optionsListEl) {
                const nodes = q.options.map((opt) => buildOptionItem(opt, selectedOpt));
                optionsListEl.replaceChildren(...nodes);
            }

            if (prevBtn) {
                prevBtn.disabled = currentIndex === 0;
                prevBtn.setAttribute('aria-disabled', String(currentIndex === 0));
            }
            if (nextBtn) {
                const isLast = currentIndex === questions.length - 1;
                nextBtn.disabled = isLast;
                nextBtn.setAttribute('aria-disabled', String(isLast));
            }

            refreshProgress();

            const url = new URL(window.location.href);
            url.searchParams.set('question', String(currentIndex + 1));
            window.history.replaceState(null, '', url);
        };

        if (animate && questionCard && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            questionCard.classList.add('is-transitioning');
            setTimeout(() => {
                applyContent();
                questionCard.classList.remove('is-transitioning');
            }, 90);
        } else {
            applyContent();
        }
    };

    const persistAnswer = async (questionId, optionId) => {
        const version = (questionVersion.get(questionId) ?? 0) + 1;
        questionVersion.set(questionId, version);
        inFlightSelection.set(questionId, optionId);
        inFlightCount += 1;
        setStatus('saving', 'Saving...');

        try {
            const response = await fetch(upsertUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    assessment_question_id: questionId,
                    assessment_option_id: optionId,
                }),
            });

            const body = await response.json().catch(() => null);
            if (!response.ok || !body?.success) {
                throw new Error(body?.message || 'Gagal menyimpan');
            }

            if (questionVersion.get(questionId) === version) {
                savedSnapshot.set(questionId, optionId);
                failedSaves.delete(questionId);
                updateLastSaved(body.last_saved_label);
            }
        } catch {
            if (questionVersion.get(questionId) === version) {
                failedSaves.set(questionId, optionId);
            }
        } finally {
            if (questionVersion.get(questionId) === version) {
                inFlightSelection.delete(questionId);
            }
            inFlightCount = Math.max(0, inFlightCount - 1);
            if (inFlightCount === 0 && !isManualSaving) {
                if (failedSaves.size > 0) {
                    setStatus('error', 'Gagal menyimpan');
                } else {
                    setStatus('saved', 'Draft tersimpan');
                }
            }
        }
    };

    const handleManualSaveDraft = async ({ showSuccessToast = true } = {}) => {
        if (isManualSaving) return;

        isManualSaving = true;
        if (saveDraftBtn) saveDraftBtn.disabled = true;
        inFlightCount += 1;
        setStatus('saving', 'Saving...');

        // Collect all answers that differ from savedSnapshot or previously failed
        const pendingMap = new Map(failedSaves);
        answers.forEach((optId, qId) => {
            if (savedSnapshot.get(qId) !== optId) {
                pendingMap.set(qId, optId);
            }
        });

        const currentQ = questions[currentIndex];
        const payload = {
            question: currentIndex + 1,
            intent: 'save',
            answers: Array.from(pendingMap.entries()).map(([qId, optId]) => ({
                assessment_question_id: qId,
                assessment_option_id: optId,
            })),
        };

        if (currentQ && answers.has(currentQ.id)) {
            payload.assessment_question_id = currentQ.id;
            payload.assessment_option_id = answers.get(currentQ.id);
        }

        try {
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            const body = await response.json().catch(() => null);
            if (!response.ok || !body?.success) {
                throw new Error(body?.message || 'Gagal menyimpan');
            }

            pendingMap.forEach((optId, qId) => {
                savedSnapshot.set(qId, optId);
                failedSaves.delete(qId);
            });
            if (currentQ && answers.has(currentQ.id)) {
                savedSnapshot.set(currentQ.id, answers.get(currentQ.id));
                failedSaves.delete(currentQ.id);
            }

            setStatus('saved', 'Draft tersimpan');
            updateLastSaved(body.last_saved_label);

            if (showSuccessToast) {
                showToast('Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.', 'success');
            }
        } catch {
            setStatus('error', 'Gagal menyimpan');
            showToast('Gagal menyimpan draft. Silakan coba kembali.', 'error');
        } finally {
            isManualSaving = false;
            if (saveDraftBtn) saveDraftBtn.disabled = false;
            inFlightCount = Math.max(0, inFlightCount - 1);
        }
    };

    if (optionsListEl) {
        optionsListEl.addEventListener('change', (event) => {
            const radio = event.target.closest('input[type="radio"][name="assessment_option_id"]');
            if (!radio) return;

            const currentQ = questions[currentIndex];
            const optionId = Number(radio.value);
            if (!currentQ || !optionId) return;

            answers.set(currentQ.id, optionId);
            updateOptionSelectionStyles(optionId);
            refreshProgress();

            // Prevent unnecessary duplicate requests for already-saved or currently saving option
            if (
                (savedSnapshot.get(currentQ.id) === optionId && !failedSaves.has(currentQ.id))
                || inFlightSelection.get(currentQ.id) === optionId
            ) {
                if (inFlightCount === 0 && failedSaves.size === 0) {
                    setStatus('saved', 'Draft tersimpan');
                }
                return;
            }

            persistAnswer(currentQ.id, optionId);
        });
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', (event) => {
            event.preventDefault();
            if (currentIndex > 0) {
                renderQuestion(currentIndex - 1, true);
            }
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', (event) => {
            event.preventDefault();
            if (currentIndex < questions.length - 1) {
                renderQuestion(currentIndex + 1, true);
            }
        });
    }

    if (saveDraftBtn) {
        saveDraftBtn.addEventListener('click', (event) => {
            event.preventDefault();
            handleManualSaveDraft({ showSuccessToast: true });
        });
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', () => {
            handleManualSaveDraft({ showSuccessToast: true });
        });
    }

    if (form) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
        });
    }

    pillButtons.forEach((pill) => {
        pill.addEventListener('click', (event) => {
            event.preventDefault();
            const targetIdx = Number(pill.dataset.jumpIndex);
            if (!Number.isNaN(targetIdx) && targetIdx !== currentIndex) {
                renderQuestion(targetIdx, true);
            }
        });
    });

    // Hydrate state cleanly on first load
    refreshProgress();
})();
