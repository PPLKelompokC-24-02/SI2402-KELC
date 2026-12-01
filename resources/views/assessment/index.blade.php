@extends('layouts.app')
@section('title', 'Career Assessment — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
@endpush

@section('content')
<div class="sa-page">
    <p class="sa-eyebrow">PENGEMBANGAN KARIER</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Career Assessment</h1>
            <p class="sa-header-desc">
                Isi asesmen karier secara bertahap untuk mengenali kecenderungan minat dan bidang kerja yang relevan di Sistem Informasi. Jawabanmu akan tersimpan sebagai draft dan dapat dilanjutkan kapan saja.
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

    @if ($totalQuestions === 0)
        <section class="sa-empty-card" aria-labelledby="empty-assessment-title">
            <span class="sa-empty-icon"><x-app.icon name="assessment" /></span>
            <h2 id="empty-assessment-title">Bank soal asesmen belum tersedia</h2>
            <p>Saat ini belum ada pertanyaan asesmen yang aktif di sistem. Silakan hubungi administrator atau periksa kembali beberapa saat lagi.</p>
        </section>
    @else
        <section class="sa-overview-card" aria-labelledby="overview-card-title">
            <div class="sa-overview-top">
                <div class="sa-overview-title-group">
                    <h2 id="overview-card-title">
                        {{ $draft ? 'Lanjutkan Draft Asesmen Karier' : 'Siap Memulai Asesmen Karier' }}
                    </h2>
                    @if ($lastSavedLabel)
                        <p class="sa-overview-saved-at">
                            Terakhir disimpan: {{ $lastSavedLabel }}
                        </p>
                    @else
                        <p class="sa-overview-saved-at">
                            {{ $draft ? 'Draft sudah dibuat dan siap diisi.' : 'Belum ada sesi asesmen yang dimulai.' }}
                        </p>
                    @endif
                </div>

                @if ($draft)
                    <span class="sa-status-pill sa-status-pill--draft">Draft</span>
                @else
                    <span class="sa-status-pill sa-status-pill--new">Belum Dimulai</span>
                @endif
            </div>

            <div class="sa-stats-grid">
                <div class="sa-stat-box">
                    <span class="sa-stat-label">Jumlah Pertanyaan</span>
                    <span class="sa-stat-value">{{ $totalQuestions }} Pertanyaan</span>
                </div>
                <div class="sa-stat-box">
                    <span class="sa-stat-label">Kategori Bidang</span>
                    <span class="sa-stat-value">{{ $categoryCount }} Kategori</span>
                </div>
                <div class="sa-stat-box">
                    <span class="sa-stat-label">Progres Pengisian</span>
                    <span class="sa-stat-value">{{ $answeredCount }} dari {{ $totalQuestions }} terjawab</span>
                </div>
            </div>

            <div class="sa-overview-progress">
                <div class="sa-overview-progress-label">
                    <span>Kelengkapan jawaban saat ini</span>
                    <strong>{{ $progressPercent }}%</strong>
                </div>
                <div class="sa-progress-track" role="progressbar" aria-valuenow="{{ $progressPercent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres pengisian Career Assessment">
                    <div class="sa-progress-fill" style="width: {{ $progressPercent }}%;"></div>
                </div>
            </div>

            <div class="sa-guidelines">
                <h3>Panduan Pengisian</h3>
                <ul>
                    <li>Pilih satu jawaban yang paling sesuai dengan kondisi atau ketertarikanmu pada setiap pernyataan.</li>
                    <li>Setiap pilihan yang kamu klik akan otomatis disimpan ke draft milik akunmu di server.</li>
                    <li>Kamu dapat berpindah antar pertanyaan, keluar halaman, lalu melanjutkannya lagi di lain waktu.</li>
                </ul>
            </div>

            <div class="sa-overview-actions">
                <form method="POST" action="{{ route('assessment.start') }}">
                    @csrf
                    <button type="submit" class="sa-button sa-button--primary">
                        <span>{{ $draft ? 'Lanjutkan Assessment' : 'Start Assessment' }}</span>
                        <x-arrow />
                    </button>
                </form>
            </div>
        </section>

        <div class="sa-overview-note">
            <x-app.icon name="assessment" />
            <p style="margin: 0;">
                Selama asesmen masih berstatus <strong>Draft</strong>, seluruh jawaban yang tersimpan tetap dapat kamu perbarui kapan saja tanpa batas waktu pengerjaan.
            </p>
        </div>
    @endif
</div>
@endsection
