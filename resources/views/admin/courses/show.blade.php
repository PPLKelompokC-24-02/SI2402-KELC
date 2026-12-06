@extends('layouts.app')
@section('title', $course->code . ' - ' . $course->name . ' — Career Compass')
@push('head')
<link rel="stylesheet" href="{{ asset('css/courses.css') }}?v={{ filemtime(public_path('css/courses.css')) }}">
@endpush
@section('content')
<div class="course-page">
    <a class="back-link" href="{{ route('admin.courses.index') }}" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted); text-decoration: none; margin-bottom: 16px;">
        <x-app.icon name="back" /> Kembali ke Manajemen Mata Kuliah
    </a>

    @if (session('status'))
        <div class="course-notice course-notice--success" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="course-notice course-notice--error" role="alert">
            {{ session('error') }}
        </div>
    @endif

    <div class="course-heading">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                <span class="course-code" style="font-size: 13px; padding: 3px 10px;">{{ $course->code }}</span>
                @if ($course->is_active)
                    <span class="course-status course-status--active"><span></span> Aktif</span>
                @else
                    <span class="course-status course-status--inactive"><span></span> Nonaktif</span>
                @endif
            </div>
            <h1>{{ $course->name }}</h1>
            <p>{{ $course->careerCategory?->name ?? 'Bidang karier belum ditentukan' }}</p>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a class="button button--primary" href="{{ route('admin.courses.edit', $course) }}">
                Edit Mata Kuliah
            </a>
            <form method="POST" action="{{ route('admin.courses.toggle-status', $course) }}" style="display: inline;">
                @csrf
                <button type="submit" class="button button--outline">
                    {{ $course->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                </button>
            </form>
            <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus mata kuliah {{ $course->code }} - {{ addslashes($course->name) }}?');" style="display: inline;">
                @csrf
                @method('DELETE')
                <button type="submit" class="button button--outline" style="color: #dc3545; border-color: #f8b4b4;">
                    Hapus
                </button>
            </form>
        </div>
    </div>

    <div class="course-show-grid">
        <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="course-detail-card">
                <h2 style="font-size: 16px; font-weight: 700; color: var(--navy); margin-top: 0; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                    Deskripsi & Capaian Pembelajaran
                </h2>
                <div style="font-size: 14px; line-height: 1.6; color: #334155;">
                    @if ($course->description)
                        <p style="white-space: pre-line; margin: 0;">{{ $course->description }}</p>
                    @else
                        <p style="color: var(--muted); font-style: italic; margin: 0;">Deskripsi mata kuliah belum dilengkapi.</p>
                    @endif
                </div>
            </div>

            <div class="course-detail-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                    <h2 style="font-size: 16px; font-weight: 700; color: var(--navy); margin: 0;">
                        Pemetaan Profesi Terkait ({{ $course->professions->count() }})
                    </h2>
                    <a class="text-link" href="{{ route('admin.courses.edit', $course) }}" style="font-size: 12px;">Ubah Pemetaan</a>
                </div>

                @if ($course->professions->isEmpty())
                    <p style="font-size: 13px; color: var(--muted); margin: 0; font-style: italic;">
                        Mata kuliah ini belum dipetakan ke profesi mana pun. Mahasiswa belum dapat melihat mata kuliah ini pada rekomendasi profesi.
                    </p>
                @else
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        @foreach ($course->professions as $profession)
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: #f8fafc; border: 1px solid var(--border); border-radius: 8px;">
                                <div>
                                    <a href="{{ route('admin.professions.show', $profession) }}" style="font-weight: 600; color: var(--navy); text-decoration: none; font-size: 14px;">
                                        {{ $profession->name }}
                                    </a>
                                    @if (! $profession->is_active)
                                        <span style="font-size: 11px; color: #dc3545; font-weight: 600; margin-left: 6px;">(Nonaktif)</span>
                                    @endif
                                    @if ($profession->careerCategory)
                                        <span style="display: block; font-size: 12px; color: var(--muted);">{{ $profession->careerCategory->name }}</span>
                                    @endif
                                </div>
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <a class="text-link" href="{{ route('admin.professions.show', $profession) }}" style="font-size: 12px;">Lihat Profesi</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="course-detail-card">
            <h2 style="font-size: 16px; font-weight: 700; color: var(--navy); margin-top: 0; margin-bottom: 16px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                Informasi Ringkas
            </h2>
            <dl style="display: grid; grid-template-columns: 1fr; gap: 12px; margin: 0; font-size: 13px;">
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Kode Mata Kuliah</dt>
                    <dd style="margin: 2px 0 0; font-weight: 600; color: var(--navy);">{{ $course->code }}</dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Bobot SKS</dt>
                    <dd style="margin: 2px 0 0; font-weight: 600; color: var(--navy);">{{ $course->sks }} SKS</dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Semester</dt>
                    <dd style="margin: 2px 0 0; font-weight: 600; color: var(--navy);">{{ $course->semester ? 'Semester ' . $course->semester : 'Fleksibel / Belum ditentukan' }}</dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Bidang Karier</dt>
                    <dd style="margin: 2px 0 0; font-weight: 600; color: var(--navy);">{{ $course->careerCategory?->name ?? 'Belum ditentukan' }}</dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Status Penawaran</dt>
                    <dd style="margin: 2px 0 0;">
                        @if ($course->is_active)
                            <span class="course-status course-status--active"><span></span> Aktif</span>
                        @else
                            <span class="course-status course-status--inactive"><span></span> Nonaktif</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Dibuat Pada</dt>
                    <dd style="margin: 2px 0 0; color: var(--navy);">{{ $course->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt style="color: var(--muted); font-size: 11px; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;">Terakhir Diperbarui</dt>
                    <dd style="margin: 2px 0 0; color: var(--navy);">{{ $course->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
                </div>
            </dl>
        </div>
    </div>
</div>
@endsection
