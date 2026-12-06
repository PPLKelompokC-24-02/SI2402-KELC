@extends('layouts.app')
@section('title', 'Publikasi Hasil Analisis — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-publication.css') }}?v={{ filemtime(public_path('css/assessor-publication.css')) }}">
@endpush

@section('content')
<div class="pub-page">
    <p class="sa-eyebrow">PENILAIAN KARIER • PUBLIKASI</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Publikasi Hasil Analisis</h1>
            <p class="sa-header-desc">
                Tinjau kelengkapan evaluasi dan rekomendasi dari pengajuan mahasiswa yang menjadi tanggung jawab Anda sebelum memublikasikan hasil.
            </p>
        </div>
        <div class="sa-header-meta" style="margin-top: 0;">
            <span class="sa-meta-pill">Menunggu Publikasi: {{ $underReviewCount }}</span>
            <span class="sa-meta-pill">Sudah Dipublikasikan: {{ $publishedCount }}</span>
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

    <section class="pub-card" aria-label="Daftar pengajuan untuk publikasi">
        <form class="pub-filters" method="GET" action="{{ route('assessor.publications.index') }}">
            <div class="pub-search-field">
                <label class="sr-only" for="keyword">Cari nama, email, atau NIM mahasiswa</label>
                <x-app.icon name="search" />
                <input
                    class="pub-control"
                    id="keyword"
                    type="search"
                    name="keyword"
                    value="{{ $keyword }}"
                    placeholder="Cari nama, NIM, atau email mahasiswa…"
                    maxlength="150"
                >
            </div>

            <div>
                <label class="sr-only" for="status">Filter status pengajuan</label>
                <select class="pub-control" id="status" name="status">
                    <option value="all" @selected($statusFilter === 'all')>Semua status</option>
                    <option value="under_review" @selected($statusFilter === 'under_review')>Siap / Menunggu Publikasi (UNDER_REVIEW)</option>
                    <option value="published" @selected($statusFilter === 'published')>Sudah Dipublikasikan (PUBLISHED)</option>
                </select>
            </div>

            <button class="sa-button sa-button--outline" type="submit">Terapkan</button>
            @if ($keyword !== '' || $statusFilter !== 'all')
                <a class="sa-back-link" style="margin-bottom: 0;" href="{{ route('assessor.publications.index') }}">Reset</a>
            @endif
        </form>

        @if ($submissions->isEmpty())
            <div class="sa-empty-card">
                <div class="sa-empty-icon">
                    <x-app.icon name="publish" />
                </div>
                <h2>Belum ada pengajuan yang perlu dipublikasikan</h2>
                <p>
                    {{ $keyword !== '' || $statusFilter !== 'all'
                        ? 'Tidak ditemukan pengajuan yang sesuai dengan filter pencarian Anda.'
                        : 'Pengajuan mahasiswa berstatus UNDER_REVIEW dan PUBLISHED yang ditugaskan kepada Anda akan muncul di halaman ini.' }}
                </p>
            </div>
        @else
            <div class="pub-table-scroll" tabindex="0" role="region" aria-label="Tabel pengajuan publikasi">
                <table class="pub-table">
                    <caption class="sr-only">Daftar pengajuan mahasiswa untuk peninjauan dan publikasi hasil analisis</caption>
                    <thead>
                        <tr>
                            <th scope="col">Mahasiswa</th>
                            <th scope="col">Versi</th>
                            <th scope="col">Status Pengajuan</th>
                            <th scope="col">Kesiapan Publikasi</th>
                            <th scope="col">Waktu Publikasi</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($submissions as $submission)
                            @php
                                $itemValidation = $validations[$submission->id] ?? null;
                                $isPublished = $submission->isPublished();
                                $isReady = (bool) ($itemValidation['ready_to_publish'] ?? false);
                            @endphp
                            <tr>
                                <td>
                                    <a class="pub-student-name" href="{{ route('assessor.publications.show', $submission) }}">
                                        {{ $submission->user->name }}
                                    </a>
                                    <span class="pub-student-meta">
                                        {{ $submission->user->nim ? 'NIM '.$submission->user->nim.' • ' : '' }}{{ $submission->user->email }}
                                    </span>
                                </td>
                                <td>Versi {{ $submission->version }}</td>
                                <td>
                                    <span class="sa-status-pill {{ $isPublished ? 'sa-status-pill--saved' : 'sa-status-pill--review' }}">
                                        {{ $submission->status }}
                                    </span>
                                </td>
                                <td>
                                    @if ($isPublished)
                                        <span class="pub-readiness-badge pub-readiness-badge--published">Dipublikasikan</span>
                                    @elseif ($isReady)
                                        <span class="pub-readiness-badge pub-readiness-badge--ready">Siap Dipublikasikan</span>
                                    @else
                                        <span class="pub-readiness-badge pub-readiness-badge--incomplete">Evaluasi Belum Lengkap</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($submission->published_at)
                                        <span>{{ $submission->published_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                                        @if ($submission->publisher)
                                            <span class="pub-student-meta">Oleh: {{ $submission->publisher->name }}</span>
                                        @endif
                                    @else
                                        <span class="pub-student-meta">Belum dipublikasikan</span>
                                    @endif
                                </td>
                                <td>
                                    <a class="sa-button sa-button--outline sa-button--small" href="{{ route('assessor.publications.show', $submission) }}">
                                        {{ $isPublished ? 'Lihat Hasil' : 'Tinjau & Publikasikan' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pub-pagination">
                <span>Menampilkan {{ $submissions->firstItem() }}–{{ $submissions->lastItem() }} dari {{ $submissions->total() }} pengajuan</span>
                <nav aria-label="Pagination publikasi">
                    @if ($submissions->onFirstPage())
                        <span class="sa-button sa-button--outline sa-button--small" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a class="sa-button sa-button--outline sa-button--small" href="{{ $submissions->previousPageUrl() }}">Sebelumnya</a>
                    @endif
                    <span>Halaman {{ $submissions->currentPage() }} / {{ $submissions->lastPage() }}</span>
                    @if ($submissions->hasMorePages())
                        <a class="sa-button sa-button--outline sa-button--small" href="{{ $submissions->nextPageUrl() }}">Berikutnya</a>
                    @else
                        <span class="sa-button sa-button--outline sa-button--small" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            </div>
        @endif
    </section>
</div>
@endsection
