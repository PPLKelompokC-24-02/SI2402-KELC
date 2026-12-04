@extends('layouts.app')
@section('title', 'Edit Data Akademik — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/academic.css') }}?v={{ filemtime(public_path('css/academic.css')) }}">
    <script src="{{ asset('js/academic.js') }}?v={{ filemtime(public_path('js/academic.js')) }}" defer></script>
@endpush

@section('content')
@php
    $hasCatalog = $catalogCourses->isNotEmpty();
    $initialMode = old('entry_mode', $errors->hasAny(['course_name', 'sks', 'course_code']) ? 'manual' : ($record->course_id ? 'catalog' : 'manual'));
@endphp

<div class="ac-page">
    <a href="{{ route('academic.index') }}" class="ac-back-link">
        <x-app.icon name="back" />
        <span>Kembali ke Academic Profile &amp; KHS</span>
    </a>

    <p class="ac-eyebrow">EDIT DATA AKADEMIK</p>

    <div class="ac-header">
        <div>
            <h1>Perbarui Data Mata Kuliah &amp; Nilai KHS</h1>
            <p class="ac-header-desc">
                Perbarui informasi semester, mata kuliah, bobot SKS, atau nilai KHS untuk memastikan data akademik yang dinilai Assessor akurat.
            </p>
        </div>
    </div>

    @if ($errors->any())
        <div class="ac-notice ac-notice--error" role="alert">
            <x-app.icon name="close" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <section class="ac-card" aria-labelledby="edit-academic-heading">
        <div class="ac-card-head">
            <div>
                <h2 id="edit-academic-heading">{{ $record->course_name }}</h2>
                <p>Semester {{ $record->semester }} • Nilai saat ini: <strong>{{ $record->grade }}</strong></p>
            </div>
        </div>

        <form method="POST" action="{{ route('academic.update', $record) }}">
            @csrf
            @method('PUT')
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
                    <select id="semester" name="semester" class="ac-control @error('semester') is-invalid @enderror" required data-semester-select data-user-touched="1">
                        @for ($sem = 1; $sem <= 14; $sem++)
                            <option value="{{ $sem }}" @selected((int) old('semester', $record->semester) === $sem)>Semester {{ $sem }}</option>
                        @endfor
                    </select>
                    @error('semester')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="ac-field">
                    <label for="grade">Nilai KHS <span class="ac-required">*</span></label>
                    <select id="grade" name="grade" class="ac-control @error('grade') is-invalid @enderror" required>
                        @foreach ($gradeOptions as $gradeKey => $gradeLabel)
                            <option value="{{ $gradeKey }}" @selected(old('grade', $record->grade) === $gradeKey)>{{ $gradeLabel }}</option>
                        @endforeach
                    </select>
                    @error('grade')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="ac-field">
                    <label for="academic_term">Periode / Tahun Ajaran</label>
                    <input id="academic_term" type="text" name="academic_term" value="{{ old('academic_term', $record->academic_term) }}" class="ac-control @error('academic_term') is-invalid @enderror" placeholder="Contoh: 2024/2025 Ganjil" maxlength="60">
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
                                    @selected((string) old('course_id', $record->course_id) === (string) $course->id)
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
                    <input id="course_code" type="text" name="course_code" value="{{ old('course_code', $record->course_code) }}" class="ac-control @error('course_code') is-invalid @enderror" maxlength="50">
                    @error('course_code')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="ac-field" data-manual-group @if ($initialMode !== 'manual') hidden @endif>
                    <label for="course_name">Nama Mata Kuliah <span class="ac-required">*</span></label>
                    <input id="course_name" type="text" name="course_name" value="{{ old('course_name', $record->course_name) }}" class="ac-control @error('course_name') is-invalid @enderror" maxlength="150">
                    @error('course_name')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="ac-field" data-manual-group @if ($initialMode !== 'manual') hidden @endif>
                    <label for="sks">Bobot SKS <span class="ac-required">*</span></label>
                    <input id="sks" type="number" name="sks" value="{{ old('sks', $record->sks) }}" min="1" max="6" class="ac-control @error('sks') is-invalid @enderror">
                    @error('sks')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="ac-field ac-field--full">
                    <label for="notes">Catatan Tambahan (Opsional)</label>
                    <input id="notes" type="text" name="notes" value="{{ old('notes', $record->notes) }}" class="ac-control @error('notes') is-invalid @enderror" maxlength="1000">
                    @error('notes')
                        <span class="ac-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="ac-form-actions">
                <a href="{{ route('academic.index') }}" class="ac-button ac-button--outline">Batal</a>
                <button type="submit" class="ac-button ac-button--primary">
                    <x-app.icon name="check" />
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </section>
</div>
@endsection
