document.addEventListener('DOMContentLoaded', () => {
    const modeButtons = document.querySelectorAll('[data-entry-mode-btn]');
    const modeInput = document.querySelector('[data-entry-mode-input]');
    const catalogGroup = document.querySelector('[data-catalog-group]');
    const manualGroups = document.querySelectorAll('[data-manual-group]');
    const courseSelect = document.querySelector('[data-course-select]');
    const previewBox = document.querySelector('[data-course-preview]');
    const semesterSelect = document.querySelector('[data-semester-select]');

    if (modeButtons.length && modeInput) {
        const applyMode = (mode) => {
            modeInput.value = mode;

            modeButtons.forEach((btn) => {
                const isActive = btn.dataset.entryModeBtn === mode;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });

            if (catalogGroup) {
                catalogGroup.hidden = mode !== 'catalog';
            }

            manualGroups.forEach((el) => {
                el.hidden = mode !== 'manual';
            });

            if (mode === 'manual' && courseSelect) {
                courseSelect.value = '';
                if (previewBox) {
                    previewBox.hidden = true;
                    previewBox.textContent = '';
                }
            }
        };

        modeButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                applyMode(btn.dataset.entryModeBtn);
            });
        });

        applyMode(modeInput.value || 'catalog');
    }

    if (courseSelect && previewBox) {
        const syncCoursePreview = () => {
            const option = courseSelect.options[courseSelect.selectedIndex];
            if (!option || !option.value) {
                previewBox.hidden = true;
                previewBox.textContent = '';
                return;
            }

            const code = option.dataset.code || '-';
            const name = option.dataset.name || '';
            const sks = option.dataset.sks || '-';
            const defaultSemester = option.dataset.semester || '';

            previewBox.textContent = `Terpilih: ${code} — ${name} (${sks} SKS${defaultSemester ? `, rekomendasi Semester ${defaultSemester}` : ''})`;
            previewBox.hidden = false;

            if (semesterSelect && !semesterSelect.dataset.userTouched && defaultSemester) {
                semesterSelect.value = defaultSemester;
            }
        };

        if (semesterSelect) {
            semesterSelect.addEventListener('change', () => {
                semesterSelect.dataset.userTouched = '1';
            });
        }

        courseSelect.addEventListener('change', syncCoursePreview);
        syncCoursePreview();
    }
});
