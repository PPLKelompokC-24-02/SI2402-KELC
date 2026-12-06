@extends('layouts.app')
@section('title', $pageTitle.' — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-submissions.css') }}?v={{ filemtime(public_path('css/assessor-submissions.css')) }}">
@endpush

@section('content')
<div class="as-page">
    <p class="sa-eyebrow">PENILAIAN KARIER • ASSESSOR</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>{{ $pageTitle }}</h1>
            <p class="sa-header-desc">{{ $pageSubtitle }}</p>
        </div>
    </div>

    @if (session('status'))
        <div class="sa-notice sa-notice--success" role="status">
            <x-app.icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    <section class="as-stats-grid" aria-label="Ringkasan pengajuan Assessor">
        <div class="as-stat-card">
            <span class="as-stat-label">Total Pengajuan Ditugaskan</span>
            <div class="as-stat-value">{{ $summary['total'] }}</div>
        </div>
        <div class="as-stat-card">
            <span class="as-stat-label">Menunggu Review</span>
            <div class="as-stat-value" style="color: var(--navy);">{{ $summary['under_review'] }}</div>
        </div>
        <div class="as-stat-card">
            <span class="as-stat-label">Belum Dinilai</span>
            <div class="as-stat-value" style="color: #8f6011;">{{ $summary['ungraded'] }}</div>
        </div>
        <div class="as-stat-card">
            <span class="as-stat-label">Revision Required</span>
            <div class="as-stat-value" style="color: #9c342a;">{{ $summary['revision_required'] }}</div>
        </div>
    </section>

    <div class="as-table-card">
        <div class="as-toolbar">
            <div class="as-filter-tabs" role="tablist" aria-label="Filter pengajuan">
                <a href="{{ route(request()->route()->getName(), array_filter(['q' => $searchQuery])) }}"
                   class="as-filter-tab {{ $currentStatus === 'all' && $currentGrade === 'all' ? 'is-active' : '' }}">
                    Semua
                </a>
                <a href="{{ route(request()->route()->getName(), array_filter(['status' => 'UNDER_REVIEW', 'q' => $searchQuery])) }}"
                   class="as-filter-tab {{ $currentStatus === 'UNDER_REVIEW' ? 'is-active' : '' }}">
                    Under Review
                </a>
                <a href="{{ route(request()->route()->getName(), array_filter(['status' => 'REVISION_REQUIRED', 'q' => $searchQuery])) }}"
                   class="as-filter-tab {{ $currentStatus === 'REVISION_REQUIRED' ? 'is-active' : '' }}">
                    Revision Required
                </a>
                <a href="{{ route(request()->route()->getName(), array_filter(['grade' => 'ungraded', 'q' => $searchQuery])) }}"
                   class="as-filter-tab {{ $currentGrade === 'ungraded' ? 'is-active' : '' }}">
                    Belum Dinilai
                </a>
                <a href="{{ route(request()->route()->getName(), array_filter(['grade' => 'graded', 'q' => $searchQuery])) }}"
                   class="as-filter-tab {{ $currentGrade === 'graded' ? 'is-active' : '' }}">
                    Sudah Dinilai
                </a>
            </div>

            <form method="GET" action="{{ route(request()->route()->getName()) }}" class="as-search-form">
                @if ($currentStatus !== 'all')
                    <input type="hidden" name="status" value="{{ $currentStatus }}">
                @endif
                @if ($currentGrade !== 'all')
                    <input type="hidden" name="grade" value="{{ $currentGrade }}">
                @endif
                <input type="search" name="q" value="{{ $searchQuery }}" class="as-control" style="padding: 7px 12px;" placeholder="Cari nama, NIM, atau email..." aria-label="Cari pengajuan mahasiswa">
                <button type="submit" class="sa-button sa-button--outline sa-button--small">Cari</button>
            </form>
        </div>

        @if ($submissions->isEmpty())
            <div class="as-empty">
                <h2>Belum ada pengajuan yang sesuai</h2>
                <p>Tidak ada pengajuan mahasiswa yang ditugaskan kepada Anda pada kriteria filter ini.</p>
            </div>
        @else
            <div class="as-table-scroll">
                <table class="as-table">
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>
                            <th>Tanggal Pengajuan</th>
                            <th>Versi</th>
                            <th>Status Pengajuan</th>
                            <th>Status Penilaian</th>
                            <th>Rekomendasi Karier</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($submissions as $item)
                            @php
                                $eval = $item->currentEvaluation();
                            @endphp
                            <tr>
                                <td>
                                    <strong style="color: var(--green); display: block;">{{ $item->user->name }}</strong>
                                    <span style="font-size: 11px; color: var(--muted);">
                                        {{ $item->user->nim ? 'NIM: '.$item->user->nim.' • ' : '' }}{{ $item->user->email }}
                                    </span>
                                </td>
                                <td style="white-space: nowrap; font-size: 12px;">
                                    {{ $item->submitted_at ? $item->submitted_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : '-' }}
                                </td>
                                <td>
                                    <span class="sa-meta-pill">v{{ $item->version }}</span>
                                </td>
                                <td>
                                    @if ($item->isRevisionRequired())
                                        <span class="sa-status-pill as-pill-revision">Revision Required</span>
                                    @elseif ($item->isPublished())
                                        <span class="sa-status-pill sa-status-pill--saved">PUBLISHED</span>
                                    @else
                                        <span class="sa-status-pill sa-status-pill--review">{{ $item->status }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($eval && $eval->hasScore())
                                        <span class="sa-status-pill as-pill-graded">Nilai: {{ $eval->formattedScore() }}</span>
                                    @else
                                        <span class="sa-status-pill as-pill-ungraded">Belum Dinilai</span>
                                    @endif
                                </td>
                                <td style="font-size: 12px;">
                                    {{ $eval?->recommendationSummary() ? \Illuminate\Support\Str::limit($eval->recommendationSummary(), 55) : '-' }}
                                </td>
                                <td>
                                    <a href="{{ route('assessor.submissions.show', $item) }}" class="sa-button sa-button--primary sa-button--small">
                                        Tinjau Detail
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
