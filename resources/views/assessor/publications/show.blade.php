@extends('layouts.app')
@section('title', 'Detail Publikasi Hasil Analisis — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-publication.css') }}?v={{ filemtime(public_path('css/assessor-publication.css')) }}">
    <script src="{{ asset('js/assessor-publication.js') }}?v={{ filemtime(public_path('js/assessor-publication.js')) }}" defer></script>
@endpush

@section('content')
@php
    $isPublished = $submission->isPublished();
    $isReadyToPublish = (bool) ($validation['ready_to_publish'] ?? false);
    $checklist = $validation['checklist'] ?? [];
@endphp

<div class="pub-page">
    <a class="sa-back-link" href="{{ route('assessor.publications.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Daftar Publikasi Hasil Analisis</span>
    </a>

    <p class="sa-eyebrow">PENILAIAN KARIER • PUBLIKASI HASIL ANALISIS</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>{{ $submission->user->name }}</h1>
            <p class="sa-header-desc">
                Pemeriksaan kelengkapan hasil evaluasi, rekomendasi karier, serta snapshot data pengajuan sebelum hasil analisis dipublikasikan kepada mahasiswa.
            </p>
            <div class="sa-header-meta">
                @if ($submission->user->nim)
                    <span class="sa-meta-pill">NIM: {{ $submission->user->nim }}</span>
                @endif
                <span class="sa-meta-pill">Versi Pengajuan: {{ $submission->version }}</span>
                @if ($submittedAtLabel)
                    <span class="sa-meta-pill">Diajukan: {{ $submittedAtLabel }}</span>
                @endif
                <span class="sa-status-pill {{ $isPublished ? 'sa-status-pill--saved' : ($submission->isRevisionRequired() ? 'sa-status-pill--revision' : 'sa-status-pill--review') }}">
                    {{ $submission->status }}
                </span>
            </div>
        </div>
        @if (! $isPublished)
            <div>
                <a class="sa-button sa-button--outline sa-button--small" href="{{ route('assessor.submissions.show', $submission) }}">
                    <x-app.icon name="edit" />
                    <span>Kelola Evaluasi (US-07)</span>
                </a>
            </div>
        @endif
    </div>

    @if (session('status'))
        <div class="sa-notice sa-notice--success" role="status">
            <x-app.icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="sa-notice sa-notice--error" role="alert">
            <x-app.icon name="close" />
            <div>
                <strong>{{ session('error') }}</strong>
                @if ($errors->any())
                    <ul class="sa-notice-list">
                        @foreach ($errors->all() as $err)
                            @if ($err !== session('error'))
                                <li>{{ $err }}</li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif

    @if ($isPublished)
        <div class="sa-notice sa-notice--success" role="status">
            <x-app.icon name="check" />
            <div>
                <strong>Hasil Analisis Telah Dipublikasikan</strong>
                <p style="margin: 4px 0 0;">
                    Dipublikasikan pada <strong>{{ $publishedAtLabel ?? '—' }}</strong>
                    @if ($submission->publisher)
                        oleh <strong>{{ $submission->publisher->name }}</strong>
                    @endif
                    . Mahasiswa pemilik pengajuan kini dapat mengakses hasil analisis ini.
                </p>
            </div>
        </div>
    @endif

    <div class="pub-two-col">
        <div>
            {{-- Panel Evaluasi & Rekomendasi --}}
            <section class="pub-card" aria-labelledby="evaluation-heading">
                <h2 class="pub-section-title" id="evaluation-heading">
                    Hasil Evaluasi &amp; Rekomendasi Karier (Versi {{ $submission->version }})
                </h2>

                @if ($evaluation)
                    <div class="pub-eval-block">
                        <span class="pub-eval-label">Skor / Nilai Evaluasi (Opsional)</span>
                        @if ($evaluation->hasScore())
                            <span class="pub-score-pill">{{ $evaluation->formattedScore() }}</span>
                        @else
                            <span class="sa-meta-pill">{{ \App\Models\AssessmentEvaluation::STATUS_UNGRADED }}</span>
                        @endif
                    </div>

                    <div class="pub-eval-block">
                        <span class="pub-eval-label">Catatan Evaluasi</span>
                        @if ($evaluation->hasEvaluationNotes())
                            <p class="pub-eval-content">{{ $evaluation->evaluation_notes }}</p>
                        @else
                            <p class="pub-eval-empty">Catatan evaluasi belum diisi atau masih kosong.</p>
                        @endif
                    </div>

                    <div class="pub-eval-block">
                        <span class="pub-eval-label">Feedback untuk Mahasiswa</span>
                        @if ($evaluation->hasFeedback())
                            <p class="pub-eval-content">{{ $evaluation->feedback }}</p>
                        @else
                            <p class="pub-eval-empty">Feedback untuk mahasiswa belum diisi atau masih kosong.</p>
                        @endif
                    </div>

                    <div class="pub-eval-block">
                        <span class="pub-eval-label">Rekomendasi Karier</span>
                        @if ($evaluation->hasCareerRecommendation())
                            <div class="pub-eval-content">
                                @if ($evaluation->recommendedCategory)
                                    <div><strong>Bidang Pekerjaan:</strong> {{ $evaluation->recommendedCategory->name }}</div>
                                @endif
                                @if ($evaluation->recommendedProfession)
                                    <div><strong>Profesi Karier:</strong> {{ $evaluation->recommendedProfession->name }}</div>
                                @endif
                                @if (trim((string) $evaluation->career_recommendation) !== '')
                                    <div style="{{ ($evaluation->recommendedCategory || $evaluation->recommendedProfession) ? 'margin-top: 8px;' : '' }}">{{ $evaluation->career_recommendation }}</div>
                                @endif
                            </div>
                        @else
                            <p class="pub-eval-empty">Rekomendasi bidang pekerjaan, profesi, atau catatan rekomendasi belum diisi.</p>
                        @endif
                    </div>
                @else
                    <p class="pub-eval-empty">
                        Belum ada data evaluasi dan rekomendasi yang tersimpan untuk pengajuan Versi {{ $submission->version }}.
                    </p>
                @endif
            </section>

            {{-- Snapshot Akademik --}}
            <section class="pub-card" aria-labelledby="snapshot-academic-heading">
                <h2 class="pub-section-title" id="snapshot-academic-heading">
                    Snapshot Data Akademik &amp; KHS ({{ $academicSnapshots->count() }} Mata Kuliah)
                </h2>
                @if ($academicSnapshots->isEmpty())
                    <p class="pub-eval-empty">Tidak ada snapshot data akademik.</p>
                @else
                    <ul class="sa-missing-list">
                        @foreach ($academicSnapshots as $item)
                            <li class="sa-missing-item">
                                <div class="sa-missing-copy">
                                    <strong>Semester {{ $item->semester }} — {{ $item->course_code ? $item->course_code.' • ' : '' }}{{ $item->course_name }}</strong>
                                    <span>{{ $item->sks }} SKS • Nilai: {{ $item->grade }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Snapshot Jawaban Assessment --}}
            <section class="pub-card" aria-labelledby="snapshot-answers-heading">
                <h2 class="pub-section-title" id="snapshot-answers-heading">
                    Snapshot Jawaban Career Assessment ({{ $answerSnapshots->count() }} Pertanyaan)
                </h2>
                @if ($answerSnapshots->isEmpty())
                    <p class="pub-eval-empty">Tidak ada snapshot jawaban asesmen.</p>
                @else
                    <ul class="sa-missing-list">
                        @foreach ($answerSnapshots as $ans)
                            <li class="sa-missing-item">
                                <div class="sa-missing-copy">
                                    <strong>{{ $ans->question_code }} ({{ $ans->category_name }})</strong>
                                    <span>{{ $ans->question_statement }}</span>
                                </div>
                                <span class="sa-meta-pill">{{ $ans->option_value }} — {{ $ans->option_label }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside aria-label="Panel kesiapan dan konfirmasi publikasi">
            <section class="pub-card">
                <h2 class="pub-section-title">Checklist Kelengkapan Publikasi</h2>

                <ul class="pub-checklist">
                    @foreach ($checklist as $item)
                        <li class="pub-checklist-item {{ $item['passed'] ? 'is-passed' : 'is-failed' }}">
                            <span class="pub-checklist-icon">
                                <x-app.icon name="{{ $item['passed'] ? 'check' : 'close' }}" />
                            </span>
                            <div class="pub-checklist-copy">
                                <strong>{{ $item['label'] }}</strong>
                                <span>{{ $item['message'] }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($isPublished)
                    <div class="sa-submitted-box" role="status">
                        <p class="sa-submitted-title">Informasi Publikasi</p>
                        <div class="sa-submitted-meta">
                            <span>Status: <strong>PUBLISHED</strong></span>
                            <span>Waktu Publikasi: <strong>{{ $publishedAtLabel ?? '—' }}</strong></span>
                            <span>Dipublikasikan oleh: <strong>{{ $submission->publisher?->name ?? '—' }}</strong></span>
                        </div>
                    </div>
                @elseif ($isReadyToPublish)
                    <button
                        type="button"
                        class="sa-button sa-button--primary sa-button--submit-review"
                        data-open-publish-modal
                    >
                        <x-app.icon name="publish" />
                        <span>Publikasikan Hasil Analisis</span>
                    </button>

                    <noscript>
                        <form method="POST" action="{{ route('assessor.publications.publish', $submission) }}" style="margin-top: 12px;">
                            @csrf
                            <button type="submit" class="sa-button sa-button--primary sa-button--submit-review">
                                <span>Konfirmasi Publikasi Hasil Analisis</span>
                            </button>
                        </form>
                    </noscript>
                @else
                    <button
                        type="button"
                        class="sa-button sa-button--analysis-bar"
                        disabled
                        aria-disabled="true"
                    >
                        <x-app.icon name="publish" />
                        <span>Publikasikan Hasil Analisis</span>
                    </button>
                    <p class="sa-analysis-hint">
                        Lengkapi seluruh kriteria evaluasi dan rekomendasi di atas sebelum memublikasikan hasil kepada mahasiswa.
                    </p>
                @endif
            </section>
        </aside>
    </div>

    @if ($isReadyToPublish && ! $isPublished)
        <dialog
            class="sa-confirm-dialog"
            id="publish-confirmation-modal"
            data-publish-modal
            aria-labelledby="publish-modal-title"
            aria-describedby="publish-modal-desc"
        >
            <div class="sa-modal-head">
                <h2 id="publish-modal-title">Konfirmasi Publikasi Hasil Analisis</h2>
                <button type="button" class="sa-modal-close" data-close-publish-modal aria-label="Tutup modal">&times;</button>
            </div>

            <div class="sa-modal-body">
                <div class="sa-modal-summary">
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Mahasiswa</span>
                        <span class="sa-modal-summary-value">{{ $submission->user->name }}</span>
                    </div>
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Versi Pengajuan</span>
                        <span class="sa-modal-summary-value">Versi {{ $submission->version }}</span>
                    </div>
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Catatan Evaluasi</span>
                        <span class="sa-modal-summary-value">{{ Str::limit($evaluation?->evaluation_notes, 70) }}</span>
                    </div>
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Rekomendasi Karier</span>
                        <span class="sa-modal-summary-value">{{ Str::limit($evaluation?->recommendationSummary(), 70) }}</span>
                    </div>
                </div>

                <p id="publish-modal-desc" class="sa-modal-warning">
                    Setelah dipublikasikan, status pengajuan berubah menjadi <strong>PUBLISHED</strong> dan hasil evaluasi beserta rekomendasi akan langsung dapat diakses oleh mahasiswa pemilik pengajuan. Publikasi tidak dapat dilakukan ulang.
                </p>
            </div>

            <div class="sa-modal-actions">
                <button type="button" class="sa-button sa-button--outline" data-close-publish-modal>
                    Batal
                </button>
                <form method="POST" action="{{ route('assessor.publications.publish', $submission) }}" data-confirm-publish-form>
                    @csrf
                    <button type="submit" class="sa-button sa-button--primary" data-confirm-publish-btn>
                        <span>Konfirmasi Publikasi</span>
                        <x-app.icon name="publish" />
                    </button>
                </form>
            </div>
        </dialog>
    @endif
</div>
@endsection
