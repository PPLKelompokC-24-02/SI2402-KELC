(() => {
    'use strict';

    const root = document.querySelector('[data-assessment]');
    if (!root) return;

    const find = (selector, scope = root) => scope.querySelector(selector);
    const show = (element, message) => {
        element.textContent = message;
        element.hidden = !message;
    };
    const flashKey = 'career-compass.assessment-notice';
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    async function api(url, method = 'GET', data) {
        const headers = { Accept: 'application/json' };
        if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrf;
        if (data !== undefined) headers['Content-Type'] = 'application/json';

        const response = await fetch(url, {
            method,
            headers,
            body: data === undefined ? null : JSON.stringify(data),
            credentials: 'same-origin',
            referrerPolicy: 'same-origin',
            signal: AbortSignal.timeout(15000),
        });

        const body = await response.json().catch(() => null);
        const errors = {
            401: 'Sesi Anda telah berakhir. Muat ulang halaman untuk masuk kembali.',
            403: 'Anda tidak memiliki izin untuk mengelola bank soal assessment.',
            404: 'Soal assessment tidak ditemukan.',
            419: 'Sesi Anda telah berubah. Muat ulang halaman sebelum mencoba lagi.',
        };

        if (!response.ok || !body) {
            const error = new Error(errors[response.status] ?? 'Permintaan gagal. Silakan coba lagi.');
            if (response.status === 422) error.fields = body?.errors;
            throw error;
        }

        return body;
    }

    function badge(element, active) {
        const dot = document.createElement('span');
        dot.setAttribute('aria-hidden', 'true');
        element.replaceChildren(dot, active ? 'Aktif' : 'Nonaktif');
        element.classList.toggle('profession-status--published', active);
    }

    function addCategories(select, categories) {
        for (const category of categories) {
            select.add(new Option(`${category.code} — ${category.name}`, category.id));
        }
    }

    async function load(render, fallbackMessage) {
        const loading = find('[data-loading]');
        const errorBox = find('[data-read-error]');
        loading.hidden = false;
        errorBox.hidden = true;

        try {
            await render();
            return true;
        } catch (error) {
            errorBox.hidden = false;
            const fieldMessage = Object.values(error.fields ?? {}).flat()[0];
            show(find('[data-read-message]'), fieldMessage ??
                (error.name === 'Error' ? error.message : fallbackMessage));
            return false;
        } finally {
            loading.hidden = true;
        }
    }

    function questionList() {
        const filters = find('[data-filters]');
        const listUrl = new URL(filters.action);
        const params = new URLSearchParams(window.location.search);
        const filterNames = ['keyword', 'assessment_category_id', 'status'];
        const applied = new URLSearchParams();
        for (const name of filterNames) {
            const value = params.get(name)?.trim();
            if (value) applied.set(name, value);
        }

        filters.elements.keyword.value = applied.get('keyword') ?? '';
        filters.elements.status.value = applied.get('status') ?? '';
        find('[data-reset]').hidden = !applied.size && !params.has('page');

        filters.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = new URLSearchParams();
            for (const [name, value] of new FormData(filters)) {
                if (value.trim()) query.set(name, value.trim());
            }
            const url = new URL(listUrl);
            url.search = query;
            window.location.assign(url);
        });

        function pageUrl(page) {
            const url = new URL(listUrl);
            url.search = applied;
            if (page !== 1) url.searchParams.set('page', page);
            return url;
        }

        function pageLink(selector, page) {
            const link = find(selector);
            if (page === null) {
                link.removeAttribute('href');
                link.setAttribute('aria-disabled', 'true');
            } else {
                link.href = pageUrl(page);
                link.removeAttribute('aria-disabled');
            }
        }

        function renderRows(questions, firstNumber) {
            const template = find('[data-row-template]');
            const rows = questions.map((question, index) => {
                const row = template.content.cloneNode(true);
                const detail = `${listUrl.pathname}/${encodeURIComponent(question.id)}`;
                const code = find('[data-code]', row);
                code.textContent = question.code;
                code.href = detail;
                find('[data-number]', row).textContent = firstNumber + index;
                find('[data-statement]', row).textContent = question.statement;
                find('[data-category]', row).textContent = question.category.name;
                find('[data-option-count]', row).textContent = question.options_count;
                badge(find('[data-status]', row), question.is_active);
                find('[data-show]', row).href = detail;
                find('[data-show]', row).setAttribute('aria-label', `Detail ${question.code}`);
                find('[data-edit]', row).href = `${detail}/edit`;
                find('[data-edit]', row).setAttribute('aria-label', `Edit ${question.code}`);

                const button = find('[data-change-status]', row);
                button.textContent = question.is_active ? 'Nonaktifkan' : 'Aktifkan';
                button.setAttribute('aria-label', `${button.textContent} ${question.code}`);
                button.dataset.questionId = question.id;
                button.addEventListener('click', () => openDialog(question));
                return row;
            });
            find('[data-rows]').replaceChildren(...rows);
        }

        async function refreshQuestions(includeCategories = false) {
            const url = new URL(root.dataset.questionsUrl, window.location.origin);
            url.search = applied;
            url.searchParams.set('sort', 'recent');
            if (params.has('page')) url.searchParams.set('page', params.get('page'));
            const results = find('[data-results]');
            const empty = find('[data-empty]');
            results.hidden = true;
            empty.hidden = true;

            return load(async () => {
                const [questions, categories] = await Promise.all([
                    api(url),
                    includeCategories ? api(root.dataset.categoriesUrl) : null,
                ]);

                if (categories) {
                    const select = filters.elements.assessment_category_id;
                    addCategories(select, categories.data);
                    select.value = applied.get('assessment_category_id') ?? '';
                    select.disabled = categories.data.length === 0;
                }

                const { data, meta } = questions;
                if (meta.current_page > meta.last_page) {
                    const destination = pageUrl(meta.last_page);
                    params.set('page', meta.last_page);
                    window.history.replaceState(null, '', destination);
                    await refreshQuestions();
                    return;
                }

                if (!data.length) {
                    find('[data-empty-title]').textContent = applied.size ? 'Soal tidak ditemukan' : 'Belum ada soal assessment';
                    find('[data-empty-description]').textContent = applied.size
                        ? 'Coba kata kunci atau filter yang lain.'
                        : 'Tambahkan soal pertama atau jalankan seeder untuk memuat bank soal awal.';
                    empty.hidden = false;
                    return;
                }

                renderRows(data, meta.from);
                find('[data-result-count]').textContent = `Menampilkan ${meta.from}–${meta.to} dari ${meta.total} soal`;
                find('[data-page-count]').textContent = `Halaman ${meta.current_page} / ${meta.last_page}`;
                pageLink('[data-previous]', meta.current_page > 1 ? meta.current_page - 1 : null);
                pageLink('[data-next]', meta.current_page < meta.last_page ? meta.current_page + 1 : null);
                results.hidden = false;
            }, 'Daftar soal gagal dimuat. Silakan coba lagi.');
        }

        const dialog = find('[data-status-dialog]');
        const cancel = find('[data-cancel-status]');
        const confirm = find('[data-confirm-status]');
        const success = find('[data-success]');
        const writeError = find('[data-write-error]');
        let pendingQuestion;

        function openDialog(question) {
            pendingQuestion = question;
            const action = question.is_active ? 'Nonaktifkan' : 'Aktifkan';
            find('[data-confirm-title]').textContent = `${action} soal ${question.code}?`;
            find('[data-confirm-description]').textContent = question.is_active
                ? 'Soal akan ditandai nonaktif. Kategori dan pilihan jawaban tetap tersimpan.'
                : 'Soal akan ditandai aktif kembali.';
            confirm.textContent = action;
            dialog.showModal();
        }

        cancel.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', (event) => {
            if (confirm.disabled) event.preventDefault();
        });
        confirm.addEventListener('click', async () => {
            if (confirm.disabled || !pendingQuestion) return;
            const question = pendingQuestion;
            cancel.disabled = confirm.disabled = true;
            confirm.textContent = 'Menyimpan…';
            show(success, '');
            show(writeError, '');

            try {
                const url = `${root.dataset.questionsUrl}/${encodeURIComponent(question.id)}`;
                await (question.is_active ? api(url, 'DELETE') : api(url, 'PATCH', { is_active: true }));
                dialog.close();
                show(success, question.is_active ? 'Soal berhasil dinonaktifkan.' : 'Soal berhasil diaktifkan kembali.');
                await refreshQuestions();
                const buttons = [...root.querySelectorAll('[data-change-status]')];
                (buttons.find((button) => button.dataset.questionId === String(question.id)) ?? filters.elements.keyword).focus();
            } catch (error) {
                dialog.close();
                show(writeError, error.name === 'Error' ? error.message : 'Status soal gagal disimpan. Silakan coba lagi.');
            } finally {
                cancel.disabled = confirm.disabled = false;
            }
        });

        try {
            show(success, sessionStorage.getItem(flashKey) ?? '');
            sessionStorage.removeItem(flashKey);
        } catch { /* The list remains usable when storage is unavailable. */ }

        refreshQuestions(true);
    }

    function questionForm() {
        const form = find('[data-editor]');
        const fields = find('[data-fields]');
        const save = find('[data-save]');
        const formError = find('[data-form-error]');
        const labels = [...form.querySelectorAll('[data-option-label]')];
        const { categoriesUrl, questionUrl, method, listUrl } = root.dataset;

        load(async () => {
            const [categories, existing] = await Promise.all([
                api(categoriesUrl),
                method === 'PUT' ? api(questionUrl) : null,
            ]);
            addCategories(form.elements.assessment_category_id, categories.data);

            if (existing) {
                const question = existing.data;
                form.elements.code.value = question.code;
                form.elements.statement.value = question.statement;
                form.elements.assessment_category_id.value = question.category.id;
                form.elements.is_active.value = question.is_active ? 'active' : 'inactive';
                const options = new Map(question.options.map(({ value, label }) => [value, label]));
                labels.forEach((input, index) => { input.value = options.get(index + 1) ?? ''; });
            }

            form.hidden = false;
            if (!categories.data.length) {
                fields.disabled = save.disabled = true;
                show(formError, 'Kategori assessment belum tersedia. Jalankan seeder untuk memuat kategori awal.');
            }
        }, 'Form soal gagal dimuat. Silakan coba lagi.');

        function clearField(input) {
            input.setAttribute('aria-invalid', 'false');
            show(document.getElementById(`${input.id}-error`), '');
        }

        function showValidation(errors) {
            const controls = Object.entries(errors).map(([key, messages]) => {
                const option = key.match(/^options\.(\d+)(?:\.|$)/);
                const input = option ? labels[Number(option[1])] : form.elements.namedItem(key);
                if (!input) return null;

                const error = document.getElementById(`${input.id}-error`);
                error.classList.add('editor-field-error');
                input.setAttribute('aria-invalid', 'true');
                show(error, messages[0]);
                return input;
            });

            show(formError, `Periksa isian soal. ${Object.values(errors).flat()[0] ?? ''}`.trim());
            (controls.find(Boolean) ?? formError).focus();
        }

        form.addEventListener('input', (event) => {
            if (event.target.getAttribute('aria-invalid') === 'true') clearField(event.target);
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (save.disabled) return;
            const { code, statement, assessment_category_id: category, is_active: status } = form.elements;
            show(formError, '');
            [code, statement, category, status, ...labels].forEach(clearField);

            const options = labels.map((input, index) => ({ value: index + 1, label: input.value.trim() }));
            const errors = {};
            if (!code.value.trim()) errors.code = ['Kode soal wajib diisi.'];
            if (!statement.value.trim()) errors.statement = ['Pernyataan soal wajib diisi.'];
            options.forEach((option, index) => {
                if (!option.label) errors[`options.${index}.label`] = ['Label pilihan jawaban wajib diisi.'];
            });
            if (Object.keys(errors).length) return showValidation(errors);

            const payload = {
                code: code.value.trim(),
                statement: statement.value.trim(),
                assessment_category_id: Number(category.value),
                is_active: status.value === 'active',
                options,
            };

            const originalLabel = save.textContent;
            fields.disabled = save.disabled = true;
            form.setAttribute('aria-busy', 'true');
            save.textContent = 'Menyimpan…';

            let saved;
            let failure;
            try {
                saved = await api(questionUrl, method, payload);
            } catch (error) {
                failure = error;
            } finally {
                fields.disabled = save.disabled = false;
                form.removeAttribute('aria-busy');
                save.textContent = originalLabel;
            }

            if (failure) {
                if (failure.fields) return showValidation(failure.fields);
                show(formError, failure.name === 'Error' ? failure.message : 'Soal gagal disimpan. Silakan coba lagi.');
                formError.focus();
                return;
            }

            try { sessionStorage.setItem(flashKey, saved.message); } catch { /* Saving is independent of browser storage. */ }
            save.disabled = true;
            window.location.assign(listUrl);
        });
    }

    function questionDetail() {
        const formatDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long', timeStyle: 'short' });
        const template = find('[data-option-template]');

        load(async () => {
            const { data: question } = await api(root.dataset.questionUrl);
            find('[data-code]').textContent = question.code;
            find('[data-statement]').textContent = question.statement;
            find('[data-category]').textContent = `${question.category.code} — ${question.category.name}`;
            badge(find('[data-status]'), question.is_active);

            for (const [selector, value] of [['[data-created]', question.created_at], ['[data-updated]', question.updated_at]]) {
                const time = find(selector);
                if (value) time.dateTime = value;
                time.textContent = value ? formatDate.format(new Date(value)) : '—';
            }

            const options = question.options.map(({ value, label }) => {
                const item = template.content.cloneNode(true);
                find('[data-value]', item).textContent = value;
                find('[data-label]', item).textContent = label;
                return item;
            });
            find('[data-options]').replaceChildren(...options);
            find('[data-detail]').hidden = find('[data-edit]').hidden = false;
        }, 'Detail soal gagal dimuat. Silakan coba lagi.');
    }

    find('[data-refresh]').addEventListener('click', () => window.location.reload());
    ({ index: questionList, form: questionForm, show: questionDetail })[root.dataset.assessment]();
})();
