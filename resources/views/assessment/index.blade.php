@extends('layouts.app')
@section('title', 'Career Assessment & Academic Analysis — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
@endpush

@section('content')
@php
    $isAssessmentReady = $totalQuestions > 0 && $answeredCount >= $totalQuestions;
    $isAcademicReady = $academicCourseCount > 0;
@endphp

<div class="sa-page sa-hub-page">
    <p class="sa-eyebrow">PENGEMBANGAN KARIER</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Career Assessment &amp; Academic Analysis</h1>
            <p class="sa-header-desc">
                Lengkapi asesmen dan data akademik Anda untuk mendapatkan analisis karier dari assessor.
            </p>
        </div>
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
            <span>{{ session('error') }}</span>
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
                    @elseif ($isAssessmentReady)
                        <span class="sa-status-pill sa-status-pill--saved">Lengkap</span>
                    @elseif ($draft)
                        <span class="sa-status-pill sa-status-pill--draft">Draft</span>
                    @else
                        <span class="sa-status-pill sa-status-pill--new">Belum Dimulai</span>
                    @endif
                </div>

                <p class="sa-hub-card-desc">
                    Lengkapi asesmen untuk membantu mengidentifikasi kecenderungan bidang karier Anda.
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
                        <span class="sa-meta-pill">{{ $totalQuestions }} Pertanyaan</span>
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
                        <form method="POST" action="{{ route('assessment.start') }}">
                            @csrf
                            <button type="submit" class="sa-button sa-button--primary">
                                <span>{{ $draft ? 'Lanjutkan Assessment' : 'Start Assessment' }}</span>
                                <x-arrow />
                            </button>
                        </form>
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
                    @if ($isAcademicReady)
                        <span class="sa-status-pill sa-status-pill--saved">Tersimpan</span>
                    @else
                        <span class="sa-status-pill sa-status-pill--new">Belum Dimulai</span>
                    @endif
                </div>

                <p class="sa-hub-card-desc">
                    Masukkan data akademik Anda agar assessor dapat mempertimbangkan performa akademik bersama hasil asesmen.
                </p>

                <div class="sa-hub-metrics">
                    <span class="sa-meta-pill">{{ $academicSemesterCount }} Semester</span>
                    <span class="sa-meta-pill">{{ $academicCourseCount }} Mata Kuliah</span>
                    <span class="sa-meta-pill">{{ $academicTotalSks }} SKS</span>
                </div>

                <div class="sa-hub-card-footer">
                    <a href="{{ route('academic.index') }}" class="sa-button sa-button--primary">
                        <span>{{ $isAcademicReady ? 'Kelola Data Akademik' : 'Enter Academic Data' }}</span>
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

        {{-- Bottom Bar: Start Analysis (US-05 preparation) --}}
        <section class="sa-analysis-gate" aria-labelledby="hub-analysis-title">
            <h2 id="hub-analysis-title" class="sr-only">Pengajuan Analisis Karier</h2>

            <div class="sa-analysis-checklist" aria-label="Status kelengkapan pengajuan">
                <span class="sa-check-chip {{ $isAssessmentReady ? 'is-done' : '' }}">
                    <x-app.icon name="check" />
                    <span>Career Assessment {{ $isAssessmentReady ? 'Lengkap' : 'Belum Lengkap' }}</span>
                </span>
                <span class="sa-check-chip {{ $isAcademicReady ? 'is-done' : '' }}">
                    <x-app.icon name="check" />
                    <span>Academic Profile &amp; KHS {{ $isAcademicReady ? 'Tersimpan' : 'Belum Diisi' }}</span>
                </span>
            </div>

            <button
                type="button"
                class="sa-button sa-button--analysis-bar"
                disabled
                aria-disabled="true"
                title="Pengajuan analisis karier dapat dilakukan setelah asesmen dan data akademik lengkap."
            >
                <x-app.icon name="send" />
                <span>Start Analysis</span>
                <x-arrow />
            </button>

            <p class="sa-analysis-hint">
                Lengkapi <strong>Career Assessment</strong> dan <strong>Academic Profile &amp; KHS</strong> terlebih dahulu sebelum mengajukan analisis karier kepada Assessor.
            </p>
        </section>
    </div>
</div>
@endsection
