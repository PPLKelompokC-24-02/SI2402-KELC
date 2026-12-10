@extends('layouts.app')
@section('title', 'Career Assessment & Academic Analysis — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <script src="{{ asset('js/assessment-hub.js') }}?v={{ filemtime(public_path('js/assessment-hub.js')) }}" defer></script>
@endpush

@section('content')
@php
    $isAssessmentReady = (bool) ($validation['assessment_complete'] ?? false);
    $isAcademicReady = (bool) ($validation['academic_complete'] ?? false);
    $isReadyToSubmit = (bool) ($validation['ready_to_submit'] ?? false);
    $missingSections = $validation['missing_sections'] ?? [];
    $isUnderReview = $draft?->isUnderReview() ?? false;
    $isRevisionRequired = $draft?->isRevisionRequired() ?? false;
    $isPublished = $draft?->isPublished() ?? false;
@endphp

<div class="sa-page sa-hub-page">
    <p class="sa-eyebrow">PENGEMBANGAN KARIER</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Career Assessment &amp; Academic Analysis</h1>
            <p class="sa-header-desc">
                Lengkapi asesmen dan data akademik Anda untuk mengajukan peninjauan kecenderungan karier kepada Assessor.
            </p>
            @unless ($isPublished)
                <div class="sa-header-meta">
                    <a class="sa-button sa-button--outline" href="{{ route('assessment.result') }}">Status &amp; Hasil Analisis</a>
                </div>
            @endunless
        </div>
        @if ($draft)
            <span class="sa-status-pill {{ $isLocked ? 'sa-status-pill--review' : ($isRevisionRequired ? 'sa-status-pill--revision' : 'sa-status-pill--draft') }}">
                {{ $draft->status }}
            </span>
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

    @if ($isUnderReview)
        <div class="sa-notice sa-notice--info" role="status">
            <x-app.icon name="assessment" />
            <div>
                <strong>Status Pengajuan: UNDER_REVIEW</strong>
                <p style="margin: 4px 0 0;">
                    Pengajuan Anda sedang ditinjau oleh Assessor
                    @if ($submittedAtLabel)
                        (dikirim pada {{ $submittedAtLabel }})
                    @endif
                    . Data Career Assessment dan Academic Profile &amp; KHS dikunci sementara selama proses review.
                </p>
            </div>
        </div>
        @elseif ($isRevisionRequired)
        <div class="sa-notice sa-notice--warning" role="status">
            <x-app.icon name="assessment" />
            <div>
                <strong>Status Pengajuan: REVISION_REQUIRED (Revision Required)</strong>
                <p style="margin: 4px 0 0;">
                    Assessor meminta perbaikan data sebelum peninjauan dilanjutkan.
                    @if ($draft->revision_notes)
                        Catatan revisi: <em>{{ $draft->revision_notes }}</em>
                    @endif
                </p>
            </div>
        </div>
    @elseif ($isPublished)
        <div class="sa-notice sa-notice--success" role="status">
            <x-app.icon name="check" />
            <div>
                <strong>Status Pengajuan: PUBLISHED</strong>
                <p style="margin: 4px 0 0;">
                    Pengajuan analisis karier Anda telah dipublikasikan
                    @if ($submittedAtLabel)
                        (diajukan pada {{ $submittedAtLabel }})
                    @endif
                    dan data pengajuan terkunci.
                </p>
            </div>
        </div>
    @endif

    <div class="sa-hub-stack">
        {{-- Card 1: Career Assessment --}}
        <section class="sa-hub-card" aria-labelledby="hub-assessment-title">
            <div class="sa-hub-card-main">
                <div class="sa-hub-card-head">
                    <h2 id="hub-assessment-title">Career Assessment</h2>
                    @if ($totalQuestions === 0)
                        <span class="sa-status-pill sa-status-pill--new">Belum Tersedia</span>
                    @elseif ($isLocked)
                        <span class="sa-status-pill sa-status-pill--review">Terkunci ({{ $draft->status }})</span>
                    @elseif ($isAssessmentReady)
                        <span class="sa-status-pill sa-status-pill--saved">Lengkap</span>
                    @elseif ($draft)
                        <span class="sa-status-pill sa-status-pill--draft">Draft</span>
                    @else
                        <span class="sa-status-pill sa-status-pill--new">Belum Dimulai</span>
                    @endif
                </div>

                <p class="sa-hub-card-desc">
                    Lengkapi seluruh pernyataan asesmen untuk membantu mengidentifikasi kecenderungan bidang karier Anda.
                </p>

                @if ($totalQuestions === 0)
                    <div class="sa-hub-inline-empty" role="status">
                        <x-app.icon name="assessment" />
                        <div>
                            <strong>Bank soal asesmen belum tersedia</strong>
                            <p>Saat ini belum ada pertanyaan asesmen yang aktif di sistem. Silakan periksa kembali beberapa saat lagi.</p>
                        </div>
                    </div>
                @else
                    <div class="sa-hub-metrics">
                        <span class="sa-meta-pill">{{ $totalQuestions }} Pertanyaan Wajib</span>
                        <span class="sa-meta-pill">{{ $categoryCount }} Kategori</span>
                        <span class="sa-meta-pill">{{ $answeredCount }} dari {{ $totalQuestions }} terjawab</span>
                    </div>

                    <div class="sa-hub-progress-wrap">
                        <div class="sa-overview-progress-label">
                            <span>Progres pengisian asesmen</span>
                            <strong>{{ $progressPercent }}%</strong>
                        </div>
                        <div class="sa-progress-track" role="progressbar" aria-valuenow="{{ $progressPercent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres pengisian Career Assessment">
                            <div class="sa-progress-fill" style="width: {{ $progressPercent }}%;"></div>
                        </div>
                    </div>

                    <div class="sa-hub-card-footer">
                        @if ($isLocked)
                            <span class="sa-locked-pill">Dikunci selama peninjauan</span>
                        @else
                            <form method="POST" action="{{ route('assessment.start') }}">
                                @csrf
                                <button type="submit" class="sa-button sa-button--primary">
                                    <span>{{ $draft ? 'Lanjutkan Assessment' : 'Start Assessment' }}</span>
                                    <x-arrow />
                                </button>
                            </form>
                        @endif
                        @if ($lastSavedLabel)
                            <span class="sa-hub-timestamp">Terakhir disimpan: {{ $lastSavedLabel }}</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="sa-hub-illustration" aria-hidden="true">
                <svg viewBox="0 0 200 160" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="12" y="10" width="176" height="140" rx="14" fill="#F4F7FA" stroke="#DCE5EE"/>
                    <rect x="34" y="26" width="96" height="108" rx="10" fill="#FFFFFF" stroke="#CFDCE7"/>
                    <rect x="64" y="20" width="36" height="12" rx="6" fill="#073763"/>
                    <circle cx="52" cy="54" r="6" fill="#EDF3F8" stroke="#073763" stroke-width="1.5"/>
                    <path d="M49.5 54l1.8 1.8 3.2-3.4" stroke="#073763" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect x="66" y="50" width="48" height="7" rx="3.5" fill="#D8E3EC"/>
                    <circle cx="52" cy="78" r="6" fill="#EDF3F8" stroke="#073763" stroke-width="1.5"/>
                    <path d="M49.5 78l1.8 1.8 3.2-3.4" stroke="#073763" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect x="66" y="74" width="40" height="7" rx="3.5" fill="#D8E3EC"/>
                    <circle cx="52" cy="102" r="6" fill="#F8F7F2" stroke="#9BB0C1" stroke-width="1.5"/>
                    <rect x="66" y="98" width="44" height="7" rx="3.5" fill="#E9EEF3"/>
                    <circle cx="146" cy="96" r="28" fill="#FFFFFF" stroke="#073763" stroke-width="2"/>
                    <circle cx="146" cy="96" r="21" fill="#EDF3F8"/>
                    <path d="M155 87l-5.5 12.5L137 105l5.5-12.5L155 87Z" fill="#073763"/>
                    <circle cx="146" cy="96" r="3" fill="#FFFFFF"/>
                </svg>
            </div>
        </section>

        {{-- Card 2: Academic Profile & KHS (US-04) --}}
        <section class="sa-hub-card" aria-labelledby="hub-academic-title">
            <div class="sa-hub-card-main">
                <div class="sa-hub-card-head">
                    <h2 id="hub-academic-title">Academic Profile &amp; KHS</h2>
                    @if ($isLocked)
                        <span class="sa-status-pill sa-status-pill--review">Terkunci ({{ $draft->status }})</span>
                    @elseif ($isAcademicReady)
                        <span class="sa-status-pill sa-status-pill--saved">Tersimpan</span>
                    @elseif ($academicCourseCount > 0)
                        <span class="sa-status-pill sa-status-pill--draft">Perlu Perbaikan</span>
                    @else
                        <span class="sa-status-pill sa-status-pill--new">Belum Dimulai</span>
                    @endif
                </div>

                <p class="sa-hub-card-desc">
                    Masukkan data akademik Anda agar Assessor dapat mempertimbangkan performa akademik bersama hasil asesmen.
                </p>

                <div class="sa-hub-metrics">
                    <span class="sa-meta-pill">{{ $academicSemesterCount }} Semester</span>
                    <span class="sa-meta-pill">{{ $academicCourseCount }} Mata Kuliah</span>
                    <span class="sa-meta-pill">{{ $academicTotalSks }} SKS</span>
                </div>

                <div class="sa-hub-card-footer">
                    <a href="{{ route('academic.index') }}" class="sa-button sa-button--primary">
                        @if ($isLocked)
                            <span>Lihat Data Akademik</span>
                        @else
                            <span>{{ $academicCourseCount > 0 ? 'Kelola Data Akademik' : 'Enter Academic Data' }}</span>
                        @endif
                        <x-arrow />
                    </a>
                    @if ($academicLastSavedLabel)
                        <span class="sa-hub-timestamp">Terakhir diperbarui: {{ $academicLastSavedLabel }}</span>
                    @else
                        <span class="sa-hub-timestamp">Input manual semester, mata kuliah, dan nilai KHS</span>
                    @endif
                </div>
            </div>

            <div class="sa-hub-illustration" aria-hidden="true">
                <svg viewBox="0 0 200 160" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="12" y="10" width="176" height="140" rx="14" fill="#F3F7F4" stroke="#D8E5DD"/>
                    <rect x="30" y="34" width="112" height="96" rx="10" fill="#FFFFFF" stroke="#C8DACF"/>
                    <rect x="44" y="50" width="52" height="8" rx="4" fill="#1E4540"/>
                    <rect x="44" y="68" width="84" height="14" rx="4" fill="#F4F8F5" stroke="#DDE8E1"/>
                    <rect x="50" y="73" width="38" height="4" rx="2" fill="#89A296"/>
                    <rect x="108" y="72" width="14" height="6" rx="3" fill="#277952"/>
                    <rect x="44" y="88" width="84" height="14" rx="4" fill="#F4F8F5" stroke="#DDE8E1"/>
                    <rect x="50" y="93" width="44" height="4" rx="2" fill="#89A296"/>
                    <rect x="108" y="92" width="14" height="6" rx="3" fill="#073763"/>
                    <rect x="44" y="108" width="84" height="14" rx="4" fill="#F4F8F5" stroke="#DDE8E1"/>
                    <rect x="50" y="113" width="32" height="4" rx="2" fill="#89A296"/>
                    <rect x="108" y="112" width="14" height="6" rx="3" fill="#277952"/>
                    <circle cx="150" cy="46" r="24" fill="#FFFFFF" stroke="#1E4540" stroke-width="2"/>
                    <path d="M137 44l13-7 13 7-13 7-13-7Z" fill="#073763"/>
                    <path d="M142 47.5v6.5c0 2.2 3.6 4 8 4s8-1.8 8-4v-6.5" stroke="#1E4540" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </div>
        </section>

        {{-- Card 3: Submission Readiness (US-05) --}}
        <section class="sa-analysis-gate" aria-labelledby="hub-analysis-title">
            <div class="sa-readiness-header">
                <div>
                    <h2 id="hub-analysis-title" class="sa-readiness-title">Submission Readiness</h2>
                    <p class="sa-readiness-subtitle">Pengajuan Analisis Karier untuk Peninjauan Assessor</p>
                </div>
                @if ($isUnderReview)
                    <span class="sa-status-pill sa-status-pill--review">UNDER_REVIEW</span>
                @elseif ($isPublished)
                    <span class="sa-status-pill sa-status-pill--saved">PUBLISHED</span>
                @elseif ($isReadyToSubmit)
                    <span class="sa-status-pill sa-status-pill--saved">Siap Diajukan</span>
                @else
                    <span class="sa-status-pill sa-status-pill--new">Belum Lengkap</span>
                @endif
            </div>

            <div class="sa-analysis-checklist" aria-label="Status kelengkapan pengajuan">
                <span class="sa-check-chip {{ $isAssessmentReady ? 'is-done' : '' }}">
                    <x-app.icon name="{{ $isAssessmentReady ? 'check' : 'close' }}" />
                    <span>Career Assessment {{ $isAssessmentReady ? 'Lengkap' : 'Belum Lengkap' }}</span>
                </span>
                <span class="sa-check-chip {{ $isAcademicReady ? 'is-done' : '' }}">
                    <x-app.icon name="{{ $isAcademicReady ? 'check' : 'close' }}" />
                    <span>Academic Profile &amp; KHS {{ $isAcademicReady ? 'Lengkap' : 'Belum Lengkap' }}</span>
                </span>
            </div>

            @if ($isUnderReview)
                <div class="sa-submitted-box" role="status">
                    <p class="sa-submitted-title">Pengajuan telah dikirim dan sedang ditinjau oleh Assessor.</p>
                    <div class="sa-submitted-meta">
                        <span>Status: <strong>UNDER_REVIEW</strong></span>
                        @if ($submittedAtLabel)
                            <span>Waktu Pengajuan: <strong>{{ $submittedAtLabel }}</strong></span>
                        @endif
                        @if ($draft?->assessor)
                            <span>Assessor Peninjau: <strong>{{ $draft->assessor->name }}</strong></span>
                        @endif
                    </div>
                    <p class="sa-analysis-hint">
                        Data Career Assessment dan Academic Profile &amp; KHS telah disimpan sebagai snapshot pengajuan dan dikunci selama proses peninjauan.
                    </p>
                </div>
            @elseif ($isPublished)
                <div class="sa-submitted-box" role="status">
                    <p class="sa-submitted-title">Pengajuan analisis karier telah selesai ditinjau dan dipublikasikan.</p>
                    <div class="sa-submitted-meta">
                        <span>Status: <strong>PUBLISHED</strong></span>
                        @if ($submittedAtLabel)
                            <span>Waktu Pengajuan: <strong>{{ $submittedAtLabel }}</strong></span>
                        @endif
                        @if (! empty($publishedAtLabel))
                            <span>Waktu Publikasi: <strong>{{ $publishedAtLabel }}</strong></span>
                        @endif
                        @if ($draft?->publisher)
                            <span>Dipublikasikan oleh: <strong>{{ $draft->publisher->name }}</strong></span>
                        @endif
                    </div>
                    <div style="margin-top: 14px;">
                        <a href="{{ route('assessment.result') }}" class="sa-button sa-button--primary">
                            <span>Lihat Hasil Analisis</span>
                            <x-arrow />
                        </a>
                    </div>
                </div>

                @if ($publishedEvaluation)
                    <div class="sa-overview-card" style="margin-top: 16px;" aria-labelledby="published-eval-heading">
                        <h3 id="published-eval-heading" style="margin: 0 0 12px; font-size: 15px; color: var(--green);">
                            Hasil Evaluasi &amp; Rekomendasi Karier (Published)
                        </h3>
                        <div class="sa-submitted-meta" style="margin-bottom: 12px;">
                            @if ($publishedEvaluation->hasScore())
                                <span>Nilai Penilaian: <strong>{{ $publishedEvaluation->formattedScore() }}</strong></span>
                            @endif
                            @if ($publishedEvaluation->recommendationSummary())
                                <span>Rekomendasi Karier: <strong>{{ $publishedEvaluation->recommendationSummary() }}</strong></span>
                            @endif
                        </div>
                        @if (filled($publishedEvaluation->evaluation_notes))
                            <p style="margin: 0 0 8px; font-size: 13px; line-height: 1.65;">
                                <strong>Catatan Evaluasi:</strong> {{ $publishedEvaluation->evaluation_notes }}
                            </p>
                        @endif
                        @if (filled($publishedEvaluation->feedback))
                            <p style="margin: 0; font-size: 13px; line-height: 1.65;">
                                <strong>Feedback Assessor:</strong> {{ $publishedEvaluation->feedback }}
                            </p>
                        @endif
                    </div>
                @endif
            @elseif (! $isReadyToSubmit)
                <div class="sa-incomplete-box" role="region" aria-label="Daftar data yang perlu dilengkapi">
                    <p class="sa-incomplete-heading">
                        Pengajuan belum dapat dilakukan. Masih ada data yang perlu dilengkapi.
                    </p>
                    @if ($missingSections !== [])
                        <ul class="sa-missing-list">
                            @foreach ($missingSections as $section)
                                <li class="sa-missing-item">
                                    <div class="sa-missing-copy">
                                        <strong>{{ $section['title'] }}</strong>
                                        <span>{{ $section['message'] }}</span>
                                    </div>
                                    <a href="{{ $section['action_url'] }}" class="sa-button sa-button--outline sa-button--small">
                                        <span>{{ $section['action_label'] }}</span>
                                        <x-arrow />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <button
                    type="button"
                    class="sa-button sa-button--analysis-bar"
                    disabled
                    aria-disabled="true"
                >
                    <x-app.icon name="send" />
                    <span>Submit for Review</span>
                    <x-arrow />
                </button>
            @else
                <p class="sa-ready-copy">
                    Seluruh data Career Assessment dan Academic Profile &amp; KHS sudah lengkap dan valid. Anda dapat mengajukan data ini kepada Assessor untuk ditinjau.
                </p>

                <button
                    type="button"
                    class="sa-button sa-button--primary sa-button--submit-review"
                    data-open-submit-modal
                >
                    <x-app.icon name="send" />
                    <span>Submit for Review</span>
                    <x-arrow />
                </button>

                <noscript>
                    <form method="POST" action="{{ route('assessment.submit') }}" style="margin-top: 12px;">
                        @csrf
                        <button type="submit" class="sa-button sa-button--primary sa-button--submit-review">
                            <span>Konfirmasi Pengajuan (Submit for Review)</span>
                        </button>
                    </form>
                </noscript>
            @endif
        </section>
    </div>

    @if ($isReadyToSubmit && ! $isLocked)
        <dialog class="sa-confirm-dialog" id="submit-confirmation-modal" data-submit-modal aria-labelledby="submit-modal-title" aria-describedby="submit-modal-desc">
            <div class="sa-modal-head">
                <h2 id="submit-modal-title">Konfirmasi Pengajuan Career Assessment</h2>
                <button type="button" class="sa-modal-close" data-close-submit-modal aria-label="Tutup modal">&times;</button>
            </div>

            <div class="sa-modal-body">
                <div class="sa-modal-summary">
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Career Assessment</span>
                        <span class="sa-modal-summary-value">Lengkap ({{ $answeredCount }} dari {{ $totalQuestions }} jawaban valid)</span>
                    </div>
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Academic Profile &amp; KHS</span>
                        <span class="sa-modal-summary-value">Lengkap ({{ $academicSemesterCount }} Semester, {{ $academicCourseCount }} Mata Kuliah, {{ $academicTotalSks }} SKS)</span>
                    </div>
                    <div class="sa-modal-summary-row">
                        <span class="sa-modal-summary-label">Tujuan Pengajuan</span>
                        <span class="sa-modal-summary-value">Dikirimkan kepada Assessor untuk ditinjau</span>
                    </div>
                </div>

                <p id="submit-modal-desc" class="sa-modal-warning">
                    Pastikan seluruh data Career Assessment dan Academic Profile &amp; KHS sudah benar. Setelah pengajuan dikirim, data yang ditinjau akan dikunci selama proses review oleh Assessor.
                </p>
            </div>

            <div class="sa-modal-actions">
                <button type="button" class="sa-button sa-button--outline" data-close-submit-modal>
                    Cancel
                </button>
                <form method="POST" action="{{ route('assessment.submit') }}" data-confirm-submit-form>
                    @csrf
                    <button type="submit" class="sa-button sa-button--primary" data-confirm-submit-btn>
                        <span>Konfirmasi Pengajuan</span>
                        <x-arrow />
                    </button>
                </form>
            </div>
        </dialog>
    @endif
</div>
@endsection
