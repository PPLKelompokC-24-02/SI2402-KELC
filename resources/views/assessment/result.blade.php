@extends('layouts.app')
@section('title', 'Hasil Analisis Karier — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-publication.css') }}?v={{ filemtime(public_path('css/assessor-publication.css')) }}">
@endpush

@section('content')
<div class="pub-page">
    <a class="sa-back-link" href="{{ route('assessment.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Career Assessment &amp; Academic Analysis</span>
    </a>

    <p class="sa-eyebrow">PENGEMBANGAN KARIER • HASIL ANALISIS</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Hasil Analisis &amp; Rekomendasi Karier</h1>
            <p class="sa-header-desc">
                Evaluasi dan rekomendasi karier yang disusun berdasarkan jawaban Career Assessment serta data Academic Profile &amp; KHS Anda.
            </p>
            <div class="sa-header-meta">
                <span class="sa-status-pill sa-status-pill--saved">{{ $submission->status }}</span>
                <span class="sa-meta-pill">Versi {{ $submission->version }}</span>
                @if ($publishedAtLabel)
                    <span class="sa-meta-pill">Dipublikasikan: {{ $publishedAtLabel }}</span>
                @endif
                <span class="sa-meta-pill">Assessor: {{ $publisherName }}</span>
            </div>
        </div>
    </div>

    <section class="pub-card" aria-labelledby="student-evaluation-heading">
        <h2 class="pub-section-title" id="student-evaluation-heading">Evaluasi &amp; Rekomendasi Assessor</h2>

        @if ($evaluation)
            @if ($evaluation->hasScore())
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Nilai Penilaian</span>
                    <span class="pub-score-pill">{{ $evaluation->formattedScore() }}</span>
                </div>
            @endif

            @if ($evaluation->hasEvaluationNotes())
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Catatan Evaluasi</span>
                    <p class="pub-eval-content">{{ $evaluation->evaluation_notes }}</p>
                </div>
            @endif

            @if ($evaluation->hasFeedback())
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Feedback Assessor</span>
                    <p class="pub-eval-content">{{ $evaluation->feedback }}</p>
                </div>
            @endif

            @if ($evaluation->hasCareerRecommendation())
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Rekomendasi Karier</span>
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
                </div>
            @endif
        @else
            <p class="pub-eval-empty">Data evaluasi belum tersedia.</p>
        @endif

        <div class="pub-disclaimer">
            Hasil analisis ini merupakan bahan pertimbangan dan referensi pengembangan diri Anda berdasarkan peninjauan Assessor, bukan penentu mutlak atau jaminan penerimaan pekerjaan tertentu.
        </div>
    </section>

    <div class="pub-two-col">
        <section class="pub-card" aria-labelledby="student-academic-snap-heading">
            <h2 class="pub-section-title" id="student-academic-snap-heading">
                Data Akademik yang Ditinjau ({{ $academicSnapshots->count() }} Mata Kuliah)
            </h2>
            @if ($academicSnapshots->isEmpty())
                <p class="pub-eval-empty">Tidak ada data akademik tercatat.</p>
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

        <section class="pub-card" aria-labelledby="student-pub-meta-heading">
            <h2 class="pub-section-title" id="student-pub-meta-heading">Detail Publikasi</h2>
            <div class="sa-modal-summary" style="margin-bottom: 0;">
                <div class="sa-modal-summary-row">
                    <span class="sa-modal-summary-label">Status</span>
                    <span class="sa-modal-summary-value">{{ $submission->status }}</span>
                </div>
                <div class="sa-modal-summary-row">
                    <span class="sa-modal-summary-label">Tanggal Pengajuan</span>
                    <span class="sa-modal-summary-value">{{ $submittedAtLabel ?? '—' }}</span>
                </div>
                <div class="sa-modal-summary-row">
                    <span class="sa-modal-summary-label">Waktu Publikasi</span>
                    <span class="sa-modal-summary-value">{{ $publishedAtLabel ?? '—' }}</span>
                </div>
                <div class="sa-modal-summary-row">
                    <span class="sa-modal-summary-label">Assessor Pemublikasi</span>
                    <span class="sa-modal-summary-value">{{ $publisherName }}</span>
                </div>
                <div class="sa-modal-summary-row">
                    <span class="sa-modal-summary-label">Total Jawaban Ditinjau</span>
                    <span class="sa-modal-summary-value">{{ $answerSnapshots->count() }} Pertanyaan</span>
                </div>
            </div>
        </section>
    </div>
</div>
@endsection
