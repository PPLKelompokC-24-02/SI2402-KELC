@extends('layouts.app')
@section('title', 'Detail Pengajuan Mahasiswa — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
@endpush

@section('content')
<div class="sa-page">
    <p class="sa-eyebrow">PENILAIAN KARIER • SNAPSHOT PENGAJUAN</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Pengajuan Analisis Karier</h1>
            <p class="sa-header-desc">
                Ringkasan data Career Assessment dan Academic Profile &amp; KHS yang telah diajukan mahasiswa untuk ditinjau.
            </p>
            <div class="sa-header-meta">
                <span class="sa-meta-pill">Mahasiswa: {{ $submission->user->name }}</span>
                @if ($submission->submitted_at)
                    <span class="sa-meta-pill">Diajukan: {{ $submission->submitted_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                @endif
                <span class="sa-status-pill sa-status-pill--review">{{ $submission->status }}</span>
            </div>
        </div>
    </div>

    <div class="sa-hub-stack">
        <section class="sa-overview-card" aria-labelledby="assessor-academic-heading">
            <h2 id="assessor-academic-heading" style="margin: 0 0 14px; font-size: 16px; color: var(--green);">
                Snapshot Data Akademik &amp; KHS ({{ $academicSnapshots->count() }} Mata Kuliah)
            </h2>
            @if ($academicSnapshots->isEmpty())
                <p style="margin: 0; font-size: 13px; color: var(--muted);">Tidak ada snapshot akademik.</p>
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

        <section class="sa-overview-card" aria-labelledby="assessor-answers-heading">
            <h2 id="assessor-answers-heading" style="margin: 0 0 14px; font-size: 16px; color: var(--green);">
                Snapshot Jawaban Career Assessment ({{ $answerSnapshots->count() }} Pertanyaan)
            </h2>
            @if ($answerSnapshots->isEmpty())
                <p style="margin: 0; font-size: 13px; color: var(--muted);">Tidak ada snapshot jawaban.</p>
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
</div>
@endsection
