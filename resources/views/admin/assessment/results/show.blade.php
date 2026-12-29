@extends('layouts.app')
@section('title', 'Detail Hasil Career Assessment — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/professions.css') }}?v={{ filemtime(public_path('css/professions.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessment.css') }}?v={{ filemtime(public_path('css/assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-assessment-results.css') }}?v={{ filemtime(public_path('css/admin-assessment-results.css')) }}">
    <script src="{{ asset('js/admin-assessment-results.js') }}?v={{ filemtime(public_path('js/admin-assessment-results.js')) }}" defer></script>
@endpush

@section('content')
<div class="profession-page assessment-page admin-results-detail-page"
    data-admin-results="show"
    data-result-url="{{ route('api.admin.assessment.results.show', $resultId, false) }}">

    <a class="back-link" href="{{ route('admin.assessments.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Monitoring Assessment</span>
    </a>

    <p class="profession-eyebrow">ADMINISTRASI • MONITORING ASSESSMENT</p>
    <div class="profession-heading">
        <div>
            <h1>Detail Hasil Career Assessment</h1>
            <p>Tinjauan read-only atas hasil evaluasi Career Assessment mahasiswa yang telah dipublikasikan oleh Assessor.</p>
        </div>
        <span class="profession-status profession-status--published" data-header-status hidden>
            <span aria-hidden="true"></span>
            Telah Dipublikasikan (Published)
        </span>
    </div>

    <p class="assessment-loading" role="status" data-loading>Memuat detail hasil evaluasi…</p>

    <div class="profession-notice profession-notice--error admin-results-error" data-read-error hidden>
        <p role="alert" data-read-message></p>
        <button class="text-link" type="button" data-refresh>Muat ulang halaman</button>
    </div>

    <noscript>
        <p class="profession-notice profession-notice--error" role="alert">Aktifkan JavaScript untuk melihat Detail Hasil Career Assessment.</p>
    </noscript>

    <div class="admin-results-sections" data-detail hidden>
        {{-- Section 1 — Informasi Mahasiswa --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-student-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 1</span>
                <h2 id="section-student-heading">Informasi Mahasiswa</h2>
            </div>
            <dl class="detail-facts admin-result-facts">
                <div>
                    <dt>Nama Mahasiswa</dt>
                    <dd data-student-name></dd>
                </div>
                <div>
                    <dt>Email</dt>
                    <dd data-student-email></dd>
                </div>
                <div>
                    <dt>Tanggal Pengajuan</dt>
                    <dd data-submitted-at></dd>
                </div>
                <div>
                    <dt>Tanggal Publikasi</dt>
                    <dd data-published-at></dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd>
                        <span class="profession-status profession-status--published">
                            <span aria-hidden="true"></span>
                            Published / Telah Dipublikasikan
                        </span>
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Section 2 — Hasil Career Assessment --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-assessment-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 2</span>
                <h2 id="section-assessment-heading">Hasil Career Assessment</h2>
            </div>

            <div class="admin-result-score-row">
                <span class="admin-result-label">Nilai Assessment</span>
                <div class="admin-result-score-value">
                    <span class="admin-result-score-badge" data-score></span>
                    <span class="admin-result-score-status" data-score-status></span>
                </div>
            </div>

            <div class="admin-result-block" data-categories-block>
                <span class="admin-result-label">Kategori Assessment Terkait</span>
                <ul class="admin-result-category-list" data-categories></ul>
                <p class="admin-result-empty" data-categories-empty hidden>Kategori assessment tidak tersedia.</p>
            </div>

            <div class="admin-result-block admin-result-meta-line" data-snapshot-summary></div>
        </section>

        {{-- Section 3 — Catatan Evaluasi --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-evaluation-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 3</span>
                <h2 id="section-evaluation-heading">Catatan Evaluasi</h2>
            </div>
            <p class="admin-result-text-box" data-evaluation-notes></p>
            <p class="admin-result-empty" data-evaluation-notes-empty hidden>Catatan evaluasi belum tersedia.</p>
        </section>

        {{-- Section 4 — Feedback Assessor --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-feedback-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 4</span>
                <h2 id="section-feedback-heading">Feedback Assessor</h2>
            </div>
            <p class="admin-result-text-box" data-feedback></p>
            <p class="admin-result-empty" data-feedback-empty hidden>Feedback Assessor belum tersedia.</p>
        </section>

        {{-- Section 5 — Rekomendasi Karier --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-recommendation-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 5</span>
                <h2 id="section-recommendation-heading">Rekomendasi Karier</h2>
            </div>
            <dl class="detail-facts admin-result-rec-facts" data-rec-structured hidden>
                <div data-rec-category-wrap hidden>
                    <dt>Bidang Karier Direkomendasikan</dt>
                    <dd data-rec-category></dd>
                </div>
                <div data-rec-profession-wrap hidden>
                    <dt>Profesi Direkomendasikan</dt>
                    <dd data-rec-profession></dd>
                </div>
            </dl>
            <div class="admin-result-block" data-rec-notes-wrap hidden>
                <span class="admin-result-label">Penjelasan Rekomendasi</span>
                <p class="admin-result-text-box" data-rec-notes></p>
            </div>
            <p class="admin-result-empty" data-rec-empty hidden>Rekomendasi karier tidak tersedia.</p>
        </section>

        {{-- Section 6 — Informasi Assessor --}}
        <section class="editor-section admin-result-card" aria-labelledby="section-assessor-heading">
            <div class="admin-result-card-head">
                <span class="admin-result-section-num">Section 6</span>
                <h2 id="section-assessor-heading">Informasi Assessor</h2>
            </div>
            <dl class="detail-facts admin-result-facts">
                <div>
                    <dt>Nama Assessor</dt>
                    <dd data-assessor-name></dd>
                </div>
                <div>
                    <dt>Tanggal Publikasi</dt>
                    <dd data-assessor-published-at></dd>
                </div>
            </dl>
        </section>

        <div class="admin-result-footer-actions">
            <a class="button button--outline" href="{{ route('admin.assessments.index') }}">
                <x-app.icon name="back" />
                <span>Kembali ke Monitoring Assessment</span>
            </a>
        </div>
    </div>
</div>
@endsection
