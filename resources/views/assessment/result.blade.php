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
            @if ($evaluation->score !== null)
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Skor / Penilaian</span>
                    <span class="pub-score-pill">{{ number_format((float) $evaluation->score, 2) }}</span>
                </div>
            @endif

            <div class="pub-eval-block">
                <span class="pub-eval-label">Ringkasan Evaluasi</span>
                <p class="pub-eval-content">{{ $evaluation->evaluation_summary }}</p>
            </div>

            @if (trim((string) $evaluation->feedback) !== '')
                <div class="pub-eval-block">
                    <span class="pub-eval-label">Feedback Assessor</span>
                    <p class="pub-eval-content">{{ $evaluation->feedback }}</p>
                </div>
            @endif

            <div class="pub-eval-block">
                <span class="pub-eval-label">Rekomendasi Karier</span>
                <p class="pub-eval-content">{{ $evaluation->recommendations }}</p>
            </div>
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
