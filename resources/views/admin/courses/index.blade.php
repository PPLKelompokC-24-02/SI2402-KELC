@extends('layouts.app')
@section('title', 'Manajemen Mata Kuliah — Career Compass')
@push('head')
<link rel="stylesheet" href="{{ asset('css/courses.css') }}?v={{ filemtime(public_path('css/courses.css')) }}">
@endpush
@section('content')
<div class="course-page">
    <p class="course-eyebrow">MANAJEMEN DATA</p>
    <div class="course-heading">
        <div>
            <h1>Manajemen Mata Kuliah</h1>
            <p>Kelola data mata kuliah dan pemetaan profesi untuk mendukung referensi akademik mahasiswa.</p>
        </div>
        <a class="button button--primary" href="{{ route('admin.courses.create') }}">
            <x-app.icon name="plus" /> Tambah Mata Kuliah
        </a>
    </div>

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

    @if ($errors->any())
        <div class="course-notice course-notice--error" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <section class="course-list-card" aria-label="Daftar mata kuliah">
        <form class="course-filters" method="GET" action="{{ route('admin.courses.index') }}">
            <div class="search-field">
                <label class="sr-only" for="keyword">Cari kode atau nama mata kuliah</label>
                <x-app.icon name="search" />
                <input class="form-control" id="keyword" type="search" name="keyword" value="{{ request('keyword') }}" placeholder="Cari kode atau nama mata kuliah…" maxlength="150">
            </div>

            <div>
                <label class="sr-only" for="status">Filter status</label>
                <select class="form-control" id="status" name="status">
                    <option value="">Semua status</option>
                    <option value="active" @selected(request('status') === 'active')>Aktif</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
                </select>
            </div>

            <div>
                <label class="sr-only" for="category">Filter kategori</label>
                <select class="form-control" id="category" name="category">
                    <option value="">Semua bidang karier</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}" @selected(request('category') == $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="sr-only" for="profession">Filter profesi</label>
                <select class="form-control" id="profession" name="profession">
                    <option value="">Semua profesi</option>
                    @foreach ($professions as $prof)
                        <option value="{{ $prof->id }}" @selected(request('profession') == $prof->id)>{{ $prof->name }}</option>
                    @endforeach
                </select>
            </div>

            <button class="button button--outline" type="submit">Terapkan</button>
            @if (request()->filled('keyword') || request()->filled('status') || request()->filled('category') || request()->filled('profession'))
                <a class="text-link" href="{{ route('admin.courses.index') }}">Reset</a>
            @endif
        </form>

        @if ($courses->isEmpty())
            <div class="course-empty">
                <x-app.icon name="book" />
                <h2>Tidak ada mata kuliah yang ditemukan</h2>
                <p>{{ request()->filled('keyword') || request()->filled('status') || request()->filled('category') || request()->filled('profession') ? 'Coba ubah kata kunci atau filter pencarian.' : 'Mulai dengan menambahkan data mata kuliah dan pemetaan profesi pertama.' }}</p>
            </div>
        @else
            <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel mata kuliah">
                <table class="course-table">
                    <caption class="sr-only">Daftar mata kuliah dan pemetaan profesi</caption>
                    <thead>
                        <tr>
                            <th scope="col">Kode</th>
                            <th scope="col">Mata Kuliah</th>
                            <th scope="col">SKS</th>
                            <th scope="col">Semester</th>
                            <th scope="col">Bidang Karier</th>
                            <th scope="col">Profesi Terkait</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($courses as $course)
                            <tr>
                                <td>
                                    <span class="course-code">{{ $course->code }}</span>
                                </td>
                                <td>
                                    <a class="course-name-link" href="{{ route('admin.courses.show', $course) }}">{{ $course->name }}</a>
                                    @if ($course->description)
                                        <p class="course-desc-excerpt">{{ Str::limit($course->description, 80) }}</p>
                                    @endif
                                </td>
                                <td>{{ $course->sks }} SKS</td>
                                <td>{{ $course->semester ? 'Semester ' . $course->semester : '—' }}</td>
                                <td>{{ $course->careerCategory?->name ?? '—' }}</td>
                                <td>
                                    @if ($course->professions->isNotEmpty())
                                        <span class="course-pill" title="{{ $course->professions->pluck('name')->join(', ') }}">
                                            {{ $course->professions->count() }} profesi
                                        </span>
                                    @else
                                        <span class="text-muted" style="font-size: 11px;">Belum dipetakan</span>
                                    @endif
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('admin.courses.toggle-status', $course) }}" style="display: inline;">
                                        @csrf
                                        <button type="submit" class="button-toggle" style="background: none; border: none; cursor: pointer; padding: 0;" title="Klik untuk mengubah status">
                                            @if ($course->is_active)
                                                <span class="course-status course-status--active"><span></span> Aktif</span>
                                            @else
                                                <span class="course-status course-status--inactive"><span></span> Nonaktif</span>
                                            @endif
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <div class="row-actions" style="display: flex; gap: 10px; align-items: center;">
                                        <a class="text-link" href="{{ route('admin.courses.show', $course) }}">Detail</a>
                                        <a class="text-link" href="{{ route('admin.courses.edit', $course) }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus mata kuliah {{ $course->code }} - {{ addslashes($course->name) }}?');" style="display: inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-link text-link--danger" style="background: none; border: none; color: #dc3545; cursor: pointer; padding: 0;">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="course-pagination" style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px; font-size: 13px; color: var(--muted); flex-wrap: wrap; gap: 12px;">
                <span>Menampilkan {{ $courses->firstItem() }}–{{ $courses->lastItem() }} dari {{ $courses->total() }} mata kuliah</span>
                <nav aria-label="Pagination mata kuliah" style="display: flex; align-items: center; gap: 8px;">
                    @if ($courses->onFirstPage())
                        <span class="button button--small button--outline" aria-disabled="true">Sebelumnya</span>
                    @else
                        <a class="button button--small button--outline" href="{{ $courses->previousPageUrl() }}">Sebelumnya</a>
                    @endif
                    <span>Halaman {{ $courses->currentPage() }} / {{ $courses->lastPage() }}</span>
                    @if ($courses->hasMorePages())
                        <a class="button button--small button--outline" href="{{ $courses->nextPageUrl() }}">Berikutnya</a>
                    @else
                        <span class="button button--small button--outline" aria-disabled="true">Berikutnya</span>
                    @endif
                </nav>
            </div>
        @endif
    </section>
</div>
@endsection
