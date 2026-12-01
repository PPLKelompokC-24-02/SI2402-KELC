@extends('layouts.app')
@section('title', ($course->exists ? 'Edit Mata Kuliah' : 'Tambah Mata Kuliah') . ' — Career Compass')
@push('head')
<link rel="stylesheet" href="{{ asset('css/courses.css') }}?v={{ filemtime(public_path('css/courses.css')) }}">
@endpush
@section('content')
<div class="course-page">
    <a class="back-link" href="{{ route('admin.courses.index') }}" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted); text-decoration: none; margin-bottom: 16px;">
        <x-app.icon name="back" /> Kembali ke Manajemen Mata Kuliah
    </a>

    <div class="course-heading">
        <div>
            <h1>{{ $course->exists ? 'Edit Mata Kuliah' : 'Tambah Mata Kuliah' }}</h1>
            <p>{{ $course->exists ? 'Perbarui informasi mata kuliah dan pemetaan profesinya.' : 'Lengkapi informasi mata kuliah beserta pemetaan ke profesi yang relevan.' }}</p>
        </div>
    </div>

    @if (session('status'))
        <div class="course-notice course-notice--success" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="course-notice course-notice--error" role="alert">
            <strong>Periksa kembali isian berikut:</strong>
            <ul style="margin: 8px 0 0 18px; padding: 0;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $course->exists ? route('admin.courses.update', $course) : route('admin.courses.store') }}">
        @csrf
        @if ($course->exists)
            @method('PUT')
        @endif

        <div class="course-detail-card" style="margin-bottom: 24px;">
            <h2 style="font-size: 16px; font-weight: 700; color: var(--navy); margin-top: 0; margin-bottom: 16px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                1. Informasi Akademik Mata Kuliah
            </h2>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <div>
                    <label for="code" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                        Kode Mata Kuliah <span style="color: #dc3545;">*</span>
                    </label>
                    <input class="form-control" id="code" type="text" name="code" value="{{ old('code', $course->code) }}" placeholder="Contoh: IF2110 / SI-101" maxlength="50" required style="width: 100%;">
                    @error('code')
                        <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="name" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                        Nama Mata Kuliah <span style="color: #dc3545;">*</span>
                    </label>
                    <input class="form-control" id="name" type="text" name="name" value="{{ old('name', $course->name) }}" placeholder="Contoh: Pemrograman Berorientasi Objek" maxlength="150" required style="width: 100%;">
                    @error('name')
                        <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <div>
                    <label for="sks" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                        Bobot SKS <span style="color: #dc3545;">*</span>
                    </label>
                    <input class="form-control" id="sks" type="number" name="sks" value="{{ old('sks', $course->sks ?? 3) }}" min="1" max="6" required style="width: 100%;">
                    @error('sks')
                        <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="semester" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                        Semester Penyajian
                    </label>
                    <select class="form-control" id="semester" name="semester" style="width: 100%;">
                        <option value="">Pilih Semester (Opsional)</option>
                        @for ($i = 1; $i <= 8; $i++)
                            <option value="{{ $i }}" @selected(old('semester', $course->semester) == $i)>Semester {{ $i }}</option>
                        @endfor
                    </select>
                    @error('semester')
                        <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="career_category_id" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                        Bidang / Kategori Karier
                    </label>
                    <select class="form-control" id="career_category_id" name="career_category_id" style="width: 100%;">
                        <option value="">Pilih Bidang Karier (Opsional)</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('career_category_id', $course->career_category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('career_category_id')
                        <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div style="margin-bottom: 16px;">
                <label for="description" style="display: block; font-size: 13px; font-weight: 600; color: var(--navy); margin-bottom: 6px;">
                    Deskripsi & Capaian Pembelajaran
                </label>
                <textarea class="form-control" id="description" name="description" rows="4" maxlength="5000" placeholder="Jelaskan ringkasan materi, capaian pembelajaran, atau relevansi mata kuliah ini..." style="width: 100%;">{{ old('description', $course->description) }}</textarea>
                @error('description')
                    <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
                @enderror
            </div>

            <div style="margin-top: 12px;">
                <input type="hidden" name="is_active" value="0">
                <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--navy); cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $course->exists ? $course->is_active : true)) style="width: 16px; height: 16px;">
                    Aktifkan mata kuliah dalam katalog (mata kuliah aktif dapat dilihat oleh mahasiswa)
                </label>
            </div>
        </div>

        <div class="course-detail-card" style="margin-bottom: 24px;">
            <h2 style="font-size: 16px; font-weight: 700; color: var(--navy); margin-top: 0; margin-bottom: 6px; border-bottom: 1px solid var(--border); padding-bottom: 8px;">
                2. Pemetaan Profesi Terkait
            </h2>
            <p style="font-size: 13px; color: var(--muted); margin-top: 0; margin-bottom: 16px;">
                Pilih profesi yang relevan dengan mata kuliah ini. Mahasiswa yang mengeksplorasi profesi tersebut akan melihat mata kuliah ini pada tab rekomendasi akademik.
            </p>

            @php
                $selectedProfessions = old('profession_ids', $course->professions->pluck('id')->all() ?? []);
            @endphp

            @if ($professions->isEmpty())
                <p style="font-size: 13px; color: var(--muted); font-style: italic;">
                    Belum ada master profesi aktif yang tersedia. Anda tetap dapat menyimpan mata kuliah ini dan menghubungkannya nanti.
                </p>
            @else
                <div class="profession-selection-grid">
                    @foreach ($professions as $profession)
                        <label class="profession-checkbox-item">
                            <input type="checkbox" name="profession_ids[]" value="{{ $profession->id }}" @checked(in_array($profession->id, $selectedProfessions))>
                            <span>
                                <strong>{{ $profession->name }}</strong>
                                @if (! $profession->is_active)
                                    <span style="font-size: 11px; color: #dc3545; font-weight: 600; margin-left: 4px;">(Nonaktif)</span>
                                @endif
                                @if ($profession->careerCategory)
                                    <span style="font-size: 11px; color: var(--muted); display: block;">{{ $profession->careerCategory->name }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif
            @error('profession_ids')
                <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
            @enderror
            @error('profession_ids.*')
                <p style="color: #dc3545; font-size: 12px; margin: 4px 0 0;">{{ $message }}</p>
            @enderror
        </div>

        <div style="display: flex; gap: 12px; align-items: center; justify-content: flex-end;">
            <a class="button button--outline" href="{{ route('admin.courses.index') }}">Batal</a>
            <button class="button button--primary" type="submit">
                {{ $course->exists ? 'Simpan Perubahan' : 'Tambah Mata Kuliah' }}
            </button>
        </div>
    </form>
</div>
@endsection
