@extends('layouts.app')
@section('title', 'Hasil Career Assessment & Academic Analysis — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-publication.css') }}?v={{ filemtime(public_path('css/assessor-publication.css')) }}">
    <script src="{{ asset('js/assessment-result.js') }}?v={{ filemtime(public_path('js/assessment-result.js')) }}" defer></script>
@endpush

@section('content')
@php
    $loadFailed = $loadFailed ?? false;
    $status = $submission->status ?? null;
    [$statusLabel, $statusStyle] = match ($status) {
        null => ['Belum Mengajukan', 'new'],
        \App\Models\AssessmentDraft::STATUS_UNDER_REVIEW => ['Sedang Ditinjau', 'review'],
        \App\Models\AssessmentDraft::STATUS_REVISION_REQUIRED => ['Perlu Revisi', 'revision'],
        \App\Models\AssessmentDraft::STATUS_PUBLISHED => ['Telah Dipublikasikan', 'saved'],
        default => ['Status Belum Tersedia', 'new'],
    };
@endphp

<div class="pub-page sa-result-page">
    <a class="sa-back-link" href="{{ route('assessment.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Career Assessment &amp; Academic Analysis</span>
    </a>

    <header class="sa-header">
        <div class="sa-header-copy">
            <h1>Hasil Career Assessment &amp; Academic Analysis</h1>
            <p class="sa-header-desc">Lihat hasil evaluasi dan rekomendasi karier berdasarkan assessment dan data akademik yang telah ditinjau oleh Assessor.</p>
            @unless ($loadFailed)
                <div class="sa-header-meta" aria-label="Status pengajuan">
                    <span class="sa-status-pill sa-status-pill--{{ $statusStyle }}">{{ $statusLabel }}</span>
                    @if ($submittedAtLabel)
                        <span class="sa-meta-pill">Tanggal pengajuan {{ $submittedAtLabel }}</span>
                    @endif
                </div>
            @endunless
        </div>
    </header>

    @if ($loadFailed || ($status === \App\Models\AssessmentDraft::STATUS_PUBLISHED && ! $evaluation))
        <section class="pub-card" aria-labelledby="result-error-heading">
            <h2 class="pub-section-title" id="result-error-heading">Hasil belum dapat dimuat</h2>
            <p class="sa-result-copy" role="alert">Terjadi kendala saat memuat status atau hasil analisis Anda. Silakan coba lagi.</p>
            @include('assessment.partials.result-refresh', ['buttonLabel' => 'Coba Lagi'])
        </section>
    @elseif (! $submission)
        <section class="pub-card" aria-labelledby="result-empty-heading">
            <h2 class="pub-section-title" id="result-empty-heading">Belum ada pengajuan</h2>
            <p class="sa-result-copy">Anda belum mengajukan Career Assessment. Lengkapi assessment dan data akademik, lalu ajukan peninjauan kepada Assessor.</p>
            <a class="sa-button sa-button--primary" href="{{ route('assessment.index') }}">Buka Assessment</a>
        </section>
    @elseif ($submission->isUnderReview())
        <section class="pub-card" aria-labelledby="result-review-heading">
            <h2 class="pub-section-title" id="result-review-heading">Peninjauan Pengajuan</h2>
            <p class="sa-result-copy">Assessor sedang memeriksa jawaban Career Assessment dan data akademik Anda. Hasil akan tersedia setelah dipublikasikan.</p>
            @include('assessment.partials.result-refresh', ['buttonLabel' => 'Perbarui Status'])
        </section>
    @elseif ($submission->isRevisionRequired())
        <section class="pub-card" aria-labelledby="result-revision-heading">
            <h2 class="pub-section-title" id="result-revision-heading">Perbaikan Pengajuan</h2>
            <p class="sa-result-copy">Assessor meminta Anda memperbaiki pengajuan sebelum peninjauan dilanjutkan.</p>
            @if (filled($submission->revision_notes))
                <h3 class="pub-eval-label">Catatan Revisi Assessor</h3>
                <p class="pub-eval-content">{{ $submission->revision_notes }}</p>
            @endif
            <div class="sa-result-actions">
                <a class="sa-button sa-button--primary" href="{{ route('assessment.fill') }}">Revisi Assessment</a>
                <a class="sa-button sa-button--outline" href="{{ route('academic.index') }}">Perbaiki Data Akademik</a>
            </div>
        </section>
    @elseif ($evaluation)
        <section class="pub-card" aria-labelledby="result-evaluation-heading">
            <h2 class="pub-section-title" id="result-evaluation-heading">Evaluasi Career Assessment</h2>
            @if ($evaluation->hasScore())
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Nilai Penilaian</span>
                    <span class="pub-score-pill">{{ $evaluation->formattedScore() }}</span>
                </div>
            @endif
            @if ($evaluation->hasEvaluationNotes())
                <p class="pub-eval-content">{{ $evaluation->evaluation_notes }}</p>
            @endif
        </section>

        <section class="pub-card" aria-labelledby="result-feedback-heading">
            <h2 class="pub-section-title" id="result-feedback-heading">Feedback Assessor</h2>
            @if ($evaluation->hasFeedback())
                <p class="pub-eval-content">{{ $evaluation->feedback }}</p>
            @endif
        </section>

        <section class="pub-card" aria-labelledby="result-recommendation-heading">
            <h2 class="pub-section-title" id="result-recommendation-heading">Rekomendasi Karier</h2>
            @if ($evaluation->recommendedCategory)
                <p class="sa-result-copy"><strong>Bidang</strong> {{ $evaluation->recommendedCategory->name }}</p>
            @endif
            @if ($evaluation->recommendedProfession)
                <p class="sa-result-copy"><strong>Profesi</strong> {{ $evaluation->recommendedProfession->name }}</p>
            @endif
            @if (filled($evaluation->career_recommendation))
                <p class="pub-eval-content">{{ $evaluation->career_recommendation }}</p>
            @endif
            <p class="pub-disclaimer">Hasil analisis ini merupakan bahan pertimbangan dalam merencanakan pengembangan karier dan bukan penentu mutlak profesi yang sesuai bagi mahasiswa.</p>
        </section>

        <div class="pub-two-col">
            <section class="pub-card" aria-labelledby="result-academic-heading">
                <h2 class="pub-section-title" id="result-academic-heading">Data Akademik yang Ditinjau</h2>
                @forelse ($submission->academicSnapshots as $item)
                    <p class="sa-result-copy">
                        <strong>Semester {{ $item->semester }} — {{ $item->course_code ? $item->course_code.' · ' : '' }}{{ $item->course_name }}</strong><br>
                        <span>{{ $item->sks }} SKS · Nilai {{ $item->grade }}</span>
                    </p>
                @empty
                    <p class="sa-result-copy">Tidak ada data akademik tercatat.</p>
                @endforelse
            </section>

            <section class="pub-card" aria-labelledby="result-publication-heading">
                <h2 class="pub-section-title" id="result-publication-heading">Detail Publikasi</h2>
                <dl class="sa-result-details">
                    <div><dt>Versi Pengajuan</dt><dd>{{ $submission->version }}</dd></div>
                    @if ($publishedAtLabel)
                        <div><dt>Tanggal Publikasi</dt><dd>{{ $publishedAtLabel }}</dd></div>
                    @endif
                    @if ($publisherName)
                        <div><dt>Assessor Pemublikasi</dt><dd>{{ $publisherName }}</dd></div>
                    @endif
                    <div><dt>Jawaban Ditinjau</dt><dd>{{ $submission->answerSnapshots->count() }} Pertanyaan</dd></div>
                </dl>
            </section>
        </div>
    @endif
</div>
@endsection
