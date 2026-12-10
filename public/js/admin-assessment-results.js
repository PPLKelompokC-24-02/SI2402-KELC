(() => {
    'use strict';

    const root = document.querySelector('[data-admin-results]');
    if (!root) return;

    const find = (selector, scope = root) => scope.querySelector(selector);
    const showText = (element, message) => {
        if (!element) return;
        element.textContent = message;
        element.hidden = !message;
    };

    async function fetchJson(url) {
        const response = await fetch(url, {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            referrerPolicy: 'same-origin',
            signal: AbortSignal.timeout(15000),
        });

        const body = await response.json().catch(() => null);
        const errors = {
            401: 'Sesi Anda telah berakhir. Muat ulang halaman untuk masuk kembali.',
            403: 'Anda tidak memiliki kewenangan Admin untuk mengakses hasil evaluasi assessment.',
            404: 'Hasil evaluasi tidak ditemukan atau belum dipublikasikan.',
            419: 'Sesi Anda telah berubah. Muat ulang halaman sebelum mencoba lagi.',
        };

        if (!response.ok || !body) {
            throw new Error(errors[response.status] ?? body?.message ?? 'Gagal memuat hasil evaluasi. Silakan coba lagi.');
        }

        return body;
    }

    async function withLoadState(render, fallbackMessage) {
        const loading = find('[data-loading]');
        const errorBox = find('[data-read-error]');
        const messageBox = find('[data-read-message]');
        loading.hidden = false;
        errorBox.hidden = true;

        try {
            await render();
        } catch (error) {
            errorBox.hidden = false;
            messageBox.textContent = error?.message || fallbackMessage;
        } finally {
            loading.hidden = true;
        }
    }

    function initIndex() {
        const filters = find('[data-filters]');
        const listUrl = new URL(filters.action, window.location.origin);
        const params = new URLSearchParams(window.location.search);
        const filterNames = ['keyword', 'sort'];
        const applied = new URLSearchParams();

        for (const name of filterNames) {
            const value = params.get(name)?.trim();
            if (value) applied.set(name, value);
        }

        if (filters.elements.keyword) {
            filters.elements.keyword.value = applied.get('keyword') ?? '';
        }
        if (filters.elements.sort) {
            filters.elements.sort.value = applied.get('sort') || 'newest';
        }
        find('[data-reset]').hidden = !applied.has('keyword')
            && (!applied.has('sort') || applied.get('sort') === 'newest')
            && !params.has('page');

        filters.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = new URLSearchParams();
            for (const [name, value] of new FormData(filters)) {
                const trimmed = String(value).trim();
                if (trimmed && !(name === 'sort' && trimmed === 'newest')) {
                    query.set(name, trimmed);
                }
            }
            const url = new URL(listUrl);
            url.search = query.toString();
            window.location.assign(url);
        });

        function pageUrl(page) {
            const url = new URL(listUrl);
            url.search = applied.toString();
            if (page !== 1) url.searchParams.set('page', String(page));
            return url;
        }

        function updatePageLink(selector, page) {
            const link = find(selector);
            if (page === null) {
                link.removeAttribute('href');
                link.setAttribute('aria-disabled', 'true');
            } else {
                link.href = pageUrl(page).toString();
                link.removeAttribute('aria-disabled');
            }
        }

        function renderRows(items, firstNumber) {
            const template = find('[data-row-template]');
            const detailBase = root.dataset.detailBaseUrl.replace(/\/$/, '');
            const rows = items.map((item, index) => {
                const row = template.content.cloneNode(true);
                const detailUrl = `${detailBase}/${encodeURIComponent(item.id)}`;
                const studentName = item.student?.name ?? '—';

                find('[data-number]', row).textContent = String(firstNumber + index);

                const nameLink = find('[data-student-name]', row);
                nameLink.textContent = studentName;
                nameLink.href = detailUrl;

                find('[data-student-email]', row).textContent = item.student?.email ?? '—';
                find('[data-assessor-name]', row).textContent = item.assessor?.name ?? '—';
                find('[data-published-at]', row).textContent = item.published_at_label ?? '—';

                const showLink = find('[data-show]', row);
                showLink.href = detailUrl;
                showLink.setAttribute('aria-label', `Lihat detail hasil evaluasi ${studentName}`);

                return row;
            });

            find('[data-rows]').replaceChildren(...rows);
        }

        async function loadList() {
            const apiUrl = new URL(root.dataset.resultsUrl, window.location.origin);
            apiUrl.search = applied.toString();
            if (params.has('page')) apiUrl.searchParams.set('page', params.get('page'));

            const resultsWrap = find('[data-results]');
            const emptyBox = find('[data-empty]');
            resultsWrap.hidden = true;
            emptyBox.hidden = true;

            await withLoadState(async () => {
                const payload = await fetchJson(apiUrl.toString());
                const items = payload.data ?? [];
                const meta = payload.meta ?? { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 };

                if (meta.total > 0 && meta.current_page > meta.last_page) {
                    const destination = pageUrl(meta.last_page);
                    params.set('page', String(meta.last_page));
                    window.history.replaceState(null, '', destination);
                    await loadList();
                    return;
                }

                if (!items.length) {
                    const hasKeyword = Boolean(applied.get('keyword'));
                    find('[data-empty-title]').textContent = hasKeyword
                        ? 'Hasil evaluasi tidak ditemukan'
                        : 'Belum ada hasil evaluasi Published';
                    find('[data-empty-description]').textContent = hasKeyword
                        ? 'Tidak ada mahasiswa dengan hasil evaluasi Published yang sesuai dengan kata kunci pencarian.'
                        : 'Hasil evaluasi Career Assessment yang telah dipublikasikan oleh Assessor akan muncul di halaman ini.';
                    emptyBox.hidden = false;
                    return;
                }

                renderRows(items, meta.from ?? 1);
                find('[data-result-count]').textContent = `Menampilkan ${meta.from}–${meta.to} dari ${meta.total} hasil evaluasi`;
                find('[data-page-count]').textContent = `Halaman ${meta.current_page} / ${meta.last_page}`;
                updatePageLink('[data-previous]', meta.current_page > 1 ? meta.current_page - 1 : null);
                updatePageLink('[data-next]', meta.current_page < meta.last_page ? meta.current_page + 1 : null);
                resultsWrap.hidden = false;
            }, 'Daftar hasil evaluasi gagal dimuat. Silakan coba lagi.');
        }

        find('[data-refresh]')?.addEventListener('click', () => loadList());
        loadList();
    }

    function initShow() {
        const detailWrap = find('[data-detail]');
        const headerStatus = find('[data-header-status]');

        async function loadDetail() {
            detailWrap.hidden = true;
            if (headerStatus) headerStatus.hidden = true;

            await withLoadState(async () => {
                const payload = await fetchJson(root.dataset.resultUrl);
                const data = payload.data;
                if (!data) {
                    throw new Error('Detail hasil evaluasi tidak tersedia.');
                }

                // Section 1: Informasi Mahasiswa
                find('[data-student-name]').textContent = data.student?.name ?? '—';
                find('[data-student-email]').textContent = data.student?.email ?? '—';
                find('[data-submitted-at]').textContent = data.submitted_at_label ?? '—';
                find('[data-published-at]').textContent = data.published_at_label ?? '—';

                // Section 2: Hasil Career Assessment
                const assessment = data.assessment ?? {};
                const scoreText = assessment.formatted_score ?? 'Belum Dinilai';
                find('[data-score]').textContent = scoreText;
                find('[data-score-status]').textContent = assessment.formatted_score
                    ? `(${assessment.score_status ?? 'Sudah Dinilai'})`
                    : 'Assessor tidak menyertakan nilai angka.';

                const categories = Array.isArray(assessment.related_categories) ? assessment.related_categories : [];
                const catList = find('[data-categories]');
                const catEmpty = find('[data-categories-empty]');
                if (categories.length > 0) {
                    catList.replaceChildren(...categories.map((name) => {
                        const li = document.createElement('li');
                        li.className = 'admin-result-category-chip';
                        li.textContent = name;
                        return li;
                    }));
                    catList.hidden = false;
                    catEmpty.hidden = true;
                } else {
                    catList.replaceChildren();
                    catList.hidden = true;
                    catEmpty.hidden = false;
                }

                const answerCount = assessment.answer_snapshots_count ?? 0;
                const academicCount = assessment.academic_snapshots_count ?? 0;
                find('[data-snapshot-summary]').textContent =
                    `Data pengajuan Versi ${data.version ?? 1}: ${answerCount} jawaban assessment dan ${academicCount} data mata kuliah ditinjau.`;

                // Section 3: Catatan Evaluasi
                const evalNotes = data.evaluation?.evaluation_notes?.trim() ?? '';
                showText(find('[data-evaluation-notes]'), evalNotes);
                find('[data-evaluation-notes-empty]').hidden = Boolean(evalNotes);

                // Section 4: Feedback Assessor
                const feedback = data.evaluation?.feedback?.trim() ?? '';
                showText(find('[data-feedback]'), feedback);
                find('[data-feedback-empty]').hidden = Boolean(feedback);

                // Section 5: Rekomendasi Karier
                const recCat = data.evaluation?.recommended_category?.name ?? '';
                const recProf = data.evaluation?.recommended_profession?.name ?? '';
                const recNotes = data.evaluation?.career_recommendation?.trim() ?? '';

                find('[data-rec-category]').textContent = recCat;
                find('[data-rec-category-wrap]').hidden = !recCat;
                find('[data-rec-profession]').textContent = recProf;
                find('[data-rec-profession-wrap]').hidden = !recProf;
                find('[data-rec-structured]').hidden = !recCat && !recProf;

                showText(find('[data-rec-notes]'), recNotes);
                find('[data-rec-notes-wrap]').hidden = !recNotes;
                find('[data-rec-empty]').hidden = Boolean(recCat || recProf || recNotes);

                // Section 6: Informasi Assessor
                find('[data-assessor-name]').textContent = data.assessor?.name ?? '—';
                find('[data-assessor-published-at]').textContent = data.assessor?.published_at_label ?? data.published_at_label ?? '—';

                if (headerStatus) headerStatus.hidden = false;
                detailWrap.hidden = false;
            }, 'Detail hasil evaluasi gagal dimuat. Silakan coba lagi.');
        }

        find('[data-refresh]')?.addEventListener('click', () => loadDetail());
        loadDetail();
    }

    if (root.dataset.adminResults === 'index') {
        initIndex();
    } else if (root.dataset.adminResults === 'show') {
        initShow();
    }
})();
