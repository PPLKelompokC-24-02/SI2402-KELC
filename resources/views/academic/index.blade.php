@extends('layouts.app')
@section('title', 'Academic Profile & KHS — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/academic.css') }}?v={{ filemtime(public_path('css/academic.css')) }}">
    <script src="{{ asset('js/academic.js') }}?v={{ filemtime(public_path('js/academic.js')) }}" defer></script>
@endpush

@section('content')
@php
    $hasCatalog = $catalogCourses->isNotEmpty();
    $initialMode = old('entry_mode', ($errors->hasAny(['course_name', 'sks', 'course_code']) || ! $hasCatalog) ? 'manual' : 'catalog');
    $gradeBadgeClass = static function (string $grade): string {
        return match ($grade) {
            'A', 'AB' => 'ac-grade-pill--high',
            'B', 'BC' => 'ac-grade-pill--mid',
            'C' => 'ac-grade-pill--warn',
            default => 'ac-grade-pill--low',
        };
    };
@endphp

<div class="ac-page">
    <a href="{{ route('assessment.index') }}" class="ac-back-link">
        <x-app.icon name="back" />
        <span>Kembali ke Career Assessment &amp; Academic Analysis</span>
    </a>

    <p class="ac-eyebrow">PENGEMBANGAN KARIER • DATA AKADEMIK</p>

    <div class="ac-header">
        <div>
            <h1>Academic Profile &amp; KHS</h1>
            <p class="ac-header-desc">
                Masukkan dan kelola data akademik berdasarkan semester, mata kuliah, dan nilai KHS secara manual agar perkembangan akademik Anda dapat menjadi bahan pertimbangan Assessor dalam analisis karier.
            </p>
        </div>
    </div>

    @if (session('status'))
        <div class="ac-notice ac-notice--success" role="status">
            <x-app.icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if (session('error'))
        <div class="ac-notice ac-notice--error" role="alert">
            <x-app.icon name="close" />
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="ac-notice ac-notice--error" role="alert">
            <x-app.icon name="close" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @if ($isLocked)
        <div class="ac-notice ac-notice--warning" role="status">
            <x-app.icon name="assessment" />
            <span>Data akademik Anda sedang dikunci sementara karena pengajuan analisis karier berstatus <strong>Under Review</strong> atau <strong>Published</strong>.</span>
        </div>
    @elseif (isset($revisionDraft) && $revisionDraft && filled($revisionDraft->revision_notes))
        <div class="ac-notice ac-notice--warning" role="status">
            <x-app.icon name="assessment" />
            <span><strong>Permintaan Revisi (Revision Required):</strong> {{ $revisionDraft->revision_notes }}</span>
        </div>
    @endif

    {{-- Summary Strip --}}
    <section class="ac-summary-grid" aria-label="Ringkasan data akademik">
        <div class="ac-summary-card">
            <span class="ac-summary-label">Semester Tercatat</span>
            <span class="ac-summary-value">{{ $totalSemesters }} Semester</span>
        </div>
        <div class="ac-summary-card">
            <span class="ac-summary-label">Total Mata Kuliah</span>
            <span class="ac-summary-value">{{ $totalCourses }} Mata Kuliah</span>
        </div>
        <div class="ac-summary-card">
            <span class="ac-summary-label">Total SKS Tercatat</span>
            <span class="ac-summary-value">{{ $totalSks }} SKS</span>
        </div>
        <div class="ac-summary-card">
            <span class="ac-summary-label">Status Data Akademik</span>
            <span class="ac-summary-value {{ $totalCourses > 0 ? 'ac-summary-value--saved' : 'ac-summary-value--empty' }}">
                {{ $totalCourses > 0 ? 'Tersimpan' : 'Belum Diisi' }}
            </span>
        </div>
    </section>

    {{-- Form Tambah Data Akademik --}}
    @if (! $isLocked)
        <section class="ac-card" aria-labelledby="add-academic-heading">
            <div class="ac-card-head">
                <div>
                    <h2 id="add-academic-heading">Tambah Mata Kuliah &amp; Nilai KHS</h2>
                    <p>Pilih mata kuliah dari katalog Sistem Informasi atau masukkan secara manual untuk mencatat nilai KHS per semester.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('academic.store') }}">
                @csrf
                <input type="hidden" name="entry_mode" value="{{ $initialMode }}" data-entry-mode-input>

                @if ($hasCatalog)
                    <div class="ac-mode-switch" role="group" aria-label="Sumber input mata kuliah">
                        <button type="button" class="ac-mode-btn {{ $initialMode === 'catalog' ? 'is-active' : '' }}" data-entry-mode-btn="catalog" aria-pressed="{{ $initialMode === 'catalog' ? 'true' : 'false' }}">
                            Pilih dari Katalog Mata Kuliah
                        </button>
                        <button type="button" class="ac-mode-btn {{ $initialMode === 'manual' ? 'is-active' : '' }}" data-entry-mode-btn="manual" aria-pressed="{{ $initialMode === 'manual' ? 'true' : 'false' }}">
                            Input Mata Kuliah Manual
                        </button>
                    </div>
                @endif

                <div class="ac-form-grid">
                    <div class="ac-field">
                        <label for="semester">Semester <span class="ac-required">*</span></label>
                        <select id="semester" name="semester" class="ac-control @error('semester') is-invalid @enderror" required data-semester-select>
                            <option value="">Pilih Semester</option>
                            @for ($sem = 1; $sem <= 14; $sem++)
                                <option value="{{ $sem }}" @selected((int) old('semester', $selectedSemester) === $sem)>Semester {{ $sem }}</option>
                            @endfor
                        </select>
                        @error('semester')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="ac-field">
                        <label for="grade">Nilai KHS <span class="ac-required">*</span></label>
                        <select id="grade" name="grade" class="ac-control @error('grade') is-invalid @enderror" required>
                            <option value="">Pilih Nilai KHS</option>
                            @foreach ($gradeOptions as $gradeKey => $gradeLabel)
                                <option value="{{ $gradeKey }}" @selected(old('grade') === $gradeKey)>{{ $gradeLabel }}</option>
                            @endforeach
                        </select>
                        @error('grade')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="ac-field">
                        <label for="academic_term">Periode / Tahun Ajaran</label>
                        <input id="academic_term" type="text" name="academic_term" value="{{ old('academic_term') }}" class="ac-control @error('academic_term') is-invalid @enderror" placeholder="Contoh: 2024/2025 Ganjil" maxlength="60">
                        @error('academic_term')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    @if ($hasCatalog)
                        <div class="ac-field ac-field--full" data-catalog-group @if ($initialMode !== 'catalog') hidden @endif>
                            <label for="course_id">Mata Kuliah Katalog <span class="ac-required">*</span></label>
                            <select id="course_id" name="course_id" class="ac-control @error('course_id') is-invalid @enderror" data-course-select>
                                <option value="">Pilih mata kuliah dari katalog</option>
                                @foreach ($catalogCourses as $course)
                                    <option
                                        value="{{ $course->id }}"
                                        data-code="{{ $course->code }}"
                                        data-name="{{ $course->name }}"
                                        data-sks="{{ $course->sks }}"
                                        data-semester="{{ $course->semester }}"
                                        @selected((string) old('course_id') === (string) $course->id)
                                    >
                                        {{ $course->code }} — {{ $course->name }} ({{ $course->sks }} SKS{{ $course->semester ? ', Sem ' . $course->semester : '' }})
                                    </option>
                                @endforeach
                            </select>
                            <div class="ac-catalog-preview" data-course-preview hidden></div>
                            @error('course_id')
                                <span class="ac-error">{{ $message }}</span>
                            @enderror
                        </div>
                    @endif

                    <div class="ac-field" data-manual-group @if ($initialMode !== 'manual') hidden @endif>
                        <label for="course_code">Kode Mata Kuliah</label>
                        <input id="course_code" type="text" name="course_code" value="{{ old('course_code') }}" class="ac-control @error('course_code') is-invalid @enderror" placeholder="Contoh: SI201" maxlength="50">
                        @error('course_code')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="ac-field" data-manual-group @if ($initialMode !== 'manual') hidden @endif>
                        <label for="course_name">Nama Mata Kuliah <span class="ac-required">*</span></label>
                        <input id="course_name" type="text" name="course_name" value="{{ old('course_name') }}" class="ac-control @error('course_name') is-invalid @enderror" placeholder="Contoh: Analisis &amp; Perancangan Sistem" maxlength="150">
                        @error('course_name')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="ac-field" data-manual-group @if ($initialMode !== 'manual') hidden @endif>
                        <label for="sks">Bobot SKS <span class="ac-required">*</span></label>
                        <input id="sks" type="number" name="sks" value="{{ old('sks', 3) }}" min="1" max="6" class="ac-control @error('sks') is-invalid @enderror">
                        @error('sks')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="ac-field ac-field--full">
                        <label for="notes">Catatan Tambahan (Opsional)</label>
                        <input id="notes" type="text" name="notes" value="{{ old('notes') }}" class="ac-control @error('notes') is-invalid @enderror" placeholder="Contoh: Mata kuliah peminatan Data Analytics atau proyek akhir bernilai tinggi" maxlength="1000">
                        @error('notes')
                            <span class="ac-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                <div class="ac-form-actions">
                    <button type="submit" class="ac-button ac-button--primary">
                        <x-app.icon name="plus" />
                        <span>Simpan Data KHS</span>
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- Daftar Data Akademik Per Semester --}}
    <div class="ac-section-toolbar">
        <h2>Riwayat Akademik per Semester</h2>

        @if ($availableSemesters->isNotEmpty())
            <nav class="ac-filter-pills" aria-label="Filter semester">
                <a href="{{ route('academic.index') }}" class="ac-filter-pill {{ $selectedSemester === null ? 'is-active' : '' }}">
                    Semua Semester
                </a>
                @foreach ($availableSemesters as $sem)
                    <a href="{{ route('academic.index', ['semester' => $sem]) }}" class="ac-filter-pill {{ $selectedSemester === (int) $sem ? 'is-active' : '' }}">
                        Semester {{ $sem }}
                    </a>
                @endforeach
            </nav>
        @endif
    </div>

    @if ($recordsBySemester->isEmpty())
        <section class="ac-empty-card" aria-labelledby="empty-academic-title">
            <span class="ac-empty-icon"><x-app.icon name="graduation" /></span>
            <h3 id="empty-academic-title">Belum ada data akademik &amp; KHS tercatat</h3>
            <p>
                {{ $selectedSemester ? 'Tidak ada mata kuliah yang tercatat pada Semester ' . $selectedSemester . '.' : 'Mulai tambahkan mata kuliah dan nilai KHS per semester menggunakan formulir di atas.' }}
            </p>
        </section>
    @else
        @foreach ($recordsBySemester as $semester => $records)
            <section class="ac-semester-card" aria-labelledby="semester-heading-{{ $semester }}">
                <header class="ac-semester-head">
                    <div class="ac-semester-title">
                        <h3 id="semester-heading-{{ $semester }}">Semester {{ $semester }}</h3>
                    </div>
                    <div class="ac-semester-meta">
                        <span class="ac-meta-badge">{{ $records->count() }} Mata Kuliah</span>
                        <span class="ac-meta-badge">{{ $records->sum('sks') }} SKS</span>
                    </div>
                </header>

                <div class="ac-table-wrap" tabindex="0" role="region" aria-label="Daftar nilai KHS Semester {{ $semester }}">
                    <table class="ac-table">
                        <thead>
                            <tr>
                                <th scope="col">Kode</th>
                                <th scope="col">Mata Kuliah</th>
                                <th scope="col">SKS</th>
                                <th scope="col">Nilai KHS</th>
                                @if (! $isLocked)
                                    <th scope="col" style="text-align: right;">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($records as $record)
                                <tr>
                                    <td>
                                        @if ($record->course_code)
                                            <span class="ac-code-pill">{{ $record->course_code }}</span>
                                        @else
                                            <span class="ac-course-sub">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ac-course-title">{{ $record->course_name }}</div>
                                        @if ($record->academic_term || $record->notes || $record->course_id)
                                            <div class="ac-course-sub">
                                                @if ($record->course_id)
                                                    <span>Katalog SI</span>
                                                @endif
                                                @if ($record->academic_term)
                                                    @if ($record->course_id) • @endif
                                                    <span>{{ $record->academic_term }}</span>
                                                @endif
                                                @if ($record->notes)
                                                    @if ($record->course_id || $record->academic_term) • @endif
                                                    <span>{{ $record->notes }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $record->sks }} SKS</td>
                                    <td>
                                        <span class="ac-grade-pill {{ $gradeBadgeClass($record->grade) }}">{{ $record->grade }}</span>
                                    </td>
                                    @if (! $isLocked)
                                        <td>
                                            <div class="ac-row-actions">
                                                <a href="{{ route('academic.edit', $record) }}" class="ac-button ac-button--outline ac-button--sm">
                                                    <x-app.icon name="edit" />
                                                    <span>Edit</span>
                                                </a>
                                                <form method="POST" action="{{ route('academic.destroy', $record) }}" onsubmit="return confirm('Hapus data mata kuliah &quot;{{ e($record->course_name) }}&quot; dari Semester {{ $record->semester }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ac-button ac-button--danger-ghost ac-button--sm">
                                                        <x-app.icon name="trash" />
                                                        <span>Hapus</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    @endif
</div>
@endsection
