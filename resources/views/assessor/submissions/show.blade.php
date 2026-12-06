@extends('layouts.app')
@section('title', 'Detail Pengajuan Mahasiswa — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessor-submissions.css') }}?v={{ filemtime(public_path('css/assessor-submissions.css')) }}">
@endpush

@section('content')
<div class="as-page">
    <a class="sa-back-link" href="{{ route('assessor.submissions.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Daftar Pengajuan</span>
    </a>

    <p class="sa-eyebrow">PENILAIAN KARIER • SNAPSHOT PENGAJUAN (VERSI {{ $submission->version }})</p>

    <div class="sa-header">
        <div class="sa-header-copy">
            <h1>Pengajuan Analisis Karier</h1>
            <p class="sa-header-desc">
                Ringkasan data Career Assessment dan Academic Profile &amp; KHS yang telah diajukan mahasiswa untuk ditinjau.
            </p>
            <div class="sa-header-meta">
                <span class="sa-meta-pill">Mahasiswa: {{ $submission->user->name }}</span>
                @if ($submission->user->nim)
                    <span class="sa-meta-pill">NIM: {{ $submission->user->nim }}</span>
                @endif
                @if ($submission->submitted_at)
                    <span class="sa-meta-pill">Diajukan: {{ $submission->submitted_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                @endif
                <span class="sa-status-pill {{ $submission->isRevisionRequired() ? 'as-pill-revision' : ($submission->isPublished() ? 'sa-status-pill--saved' : 'sa-status-pill--review') }}">
                    {{ $submission->statusLabel() }}
                </span>
                <span class="sa-status-pill {{ $savedScore !== null ? 'as-pill-graded' : 'as-pill-ungraded' }}">
                    @if ($savedScore !== null)
                        Sudah Dinilai • Nilai: {{ $savedScore }}
                    @else
                        Belum Dinilai
                    @endif
                </span>
            </div>
        </div>
    </div>

    @if (session('status'))
        <div class="sa-notice sa-notice--success" role="status">
            <x-app.icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="sa-notice sa-notice--error" role="alert">
            <x-app.icon name="close" />
            <div>
                <strong>Periksa kembali isian formulir Anda:</strong>
                <ul class="sa-notice-list">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($submission->isRevisionRequired() && filled($submission->revision_notes))
        <div class="sa-notice sa-notice--warning" role="status">
            <x-app.icon name="assessment" />
            <div>
                <strong>Menunggu Revisi Mahasiswa (Revision Required)</strong>
                <p style="margin: 4px 0 0;">Catatan revisi terakhir: <em>{{ $submission->revision_notes }}</em></p>
            </div>
        </div>
    @endif

    @if ($currentEvaluation && ! $submission->isPublished())
        <div class="sa-notice sa-notice--info" role="status">
            <x-app.icon name="assessment" />
            <div>
                <strong>Evaluasi Tersimpan (Internal / Belum Dipublikasikan)</strong>
                <p style="margin: 4px 0 0;">Evaluasi dan nilai yang tersimpan belum dipublikasikan sehingga belum ditampilkan sebagai hasil akhir kepada mahasiswa.</p>
            </div>
        </div>
    @endif

    <div class="as-review-layout">
        <!-- Kolom Kiri: Snapshot Data Pengajuan (US-06 AC-02) -->
        <div class="as-stack">
            <section class="sa-overview-card" aria-labelledby="assessor-academic-heading">
                <h2 id="assessor-academic-heading" style="margin: 0 0 14px; font-size: 16px; color: var(--green);">
                    Snapshot Data Akademik &amp; KHS ({{ $academicSnapshots->count() }} Mata Kuliah)
                </h2>
                @if ($academicSnapshots->isEmpty())
                    <p style="margin: 0; font-size: 13px; color: var(--muted);">Tidak ada snapshot akademik.</p>
                @else
                    <div class="as-table-scroll">
                        <table class="as-table">
                            <thead>
                                <tr>
                                    <th>Semester</th>
                                    <th>Mata Kuliah</th>
                                    <th>SKS</th>
                                    <th>Nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($academicSnapshots as $item)
                                    <tr>
                                        <td style="white-space: nowrap;">Semester {{ $item->semester }}</td>
                                        <td>
                                            <strong>{{ $item->course_code ? $item->course_code.' • ' : '' }}{{ $item->course_name }}</strong>
                                            @if ($item->academic_term)
                                                <div style="font-size: 11px; color: var(--muted);">{{ $item->academic_term }}</div>
                                            @endif
                                            @if ($item->notes)
                                                <div style="font-size: 11px; color: var(--muted);">{{ $item->notes }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $item->sks }}</td>
                                        <td><strong>{{ $item->grade }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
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

        <!-- Kolom Kanan: Penilaian, Evaluasi, Rekomendasi & Permintaan Revisi (US-06 & US-07) -->
        <div class="as-stack">
            <section class="sa-overview-card" aria-labelledby="assessor-evaluation-heading">
                <h2 id="assessor-evaluation-heading" style="margin: 0 0 6px; font-size: 16px; color: var(--green);">
                    Evaluasi, Feedback &amp; Rekomendasi Karier
                </h2>
                <p style="margin: 0 0 16px; font-size: 12.5px; color: var(--muted);">
                    Berikan catatan evaluasi, feedback, nilai penilaian, serta rekomendasi bidang pekerjaan atau profesi untuk pengajuan versi {{ $submission->version }}.
                </p>

                <div class="as-meta-box">
                    <div>
                        <div class="as-meta-label">Status Penilaian</div>
                        <div class="as-meta-value">
                            {{ $savedScore !== null ? 'Sudah Dinilai ('.$savedScore.')' : 'Belum Dinilai' }}
                        </div>
                    </div>
                    <div>
                        <div class="as-meta-label">Waktu Evaluasi</div>
                        <div class="as-meta-value" style="font-size: 12px;">
                            {{ $currentEvaluation?->evaluated_at ? $currentEvaluation->evaluated_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : '-' }}
                        </div>
                    </div>
                    <div>
                        <div class="as-meta-label">Status Publikasi</div>
                        <div class="as-meta-value" style="font-size: 12px;">
                            {{ $submission->isPublished() ? 'Dipublikasikan' : 'Belum Dipublikasikan' }}
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('assessor.submissions.evaluation.update', $submission) }}">
                    @csrf
                    @method('PUT')

                    <div class="as-field-group">
                        <label for="score">Nilai Penilaian (0 - 100)</label>
                        <input
                            id="score"
                            name="score"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            class="as-control"
                            value="{{ old('score', $currentEvaluation?->score) }}"
                            placeholder="Kosongkan apabila status masih Belum Dinilai"
                            {{ $submission->isPublished() ? 'disabled' : '' }}
                        >
                        <p class="as-field-help">Biarkan kosong jika belum menetapkan nilai angka (status tetap Belum Dinilai).</p>
                        @error('score')
                            <p class="as-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="as-field-group">
                        <label for="evaluation_notes">Catatan Evaluasi <span class="as-required">*</span></label>
                        <textarea
                            id="evaluation_notes"
                            name="evaluation_notes"
                            class="as-control"
                            rows="4"
                            placeholder="Tuliskan hasil evaluasi berdasarkan jawaban Career Assessment dan data akademik/KHS mahasiswa..."
                            {{ $submission->isPublished() ? 'disabled' : 'required' }}
                        >{{ old('evaluation_notes', $currentEvaluation?->evaluation_notes) }}</textarea>
                        @error('evaluation_notes')
                            <p class="as-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="as-field-group">
                        <label for="feedback">Feedback untuk Mahasiswa <span class="as-required">*</span></label>
                        <textarea
                            id="feedback"
                            name="feedback"
                            class="as-control"
                            rows="3"
                            placeholder="Tuliskan feedback konstruktif untuk pengembangan kompetensi mahasiswa..."
                            {{ $submission->isPublished() ? 'disabled' : 'required' }}
                        >{{ old('feedback', $currentEvaluation?->feedback) }}</textarea>
                        @error('feedback')
                            <p class="as-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="as-two-col">
                        <div class="as-field-group">
                            <label for="recommended_career_category_id">Rekomendasi Bidang Pekerjaan</label>
                            <select
                                id="recommended_career_category_id"
                                name="recommended_career_category_id"
                                class="as-control"
                                {{ $submission->isPublished() ? 'disabled' : '' }}
                            >
                                <option value="">-- Pilih Bidang --</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" {{ (int) old('recommended_career_category_id', $currentEvaluation?->recommended_career_category_id) === (int) $category->id ? 'selected' : '' }}>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('recommended_career_category_id')
                                <p class="as-field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="as-field-group">
                            <label for="recommended_profession_id">Rekomendasi Profesi</label>
                            <select
                                id="recommended_profession_id"
                                name="recommended_profession_id"
                                class="as-control"
                                {{ $submission->isPublished() ? 'disabled' : '' }}
                            >
                                <option value="">-- Pilih Profesi --</option>
                                @foreach ($professions as $profession)
                                    <option value="{{ $profession->id }}" {{ (int) old('recommended_profession_id', $currentEvaluation?->recommended_profession_id) === (int) $profession->id ? 'selected' : '' }}>
                                        {{ $profession->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('recommended_profession_id')
                                <p class="as-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="as-field-group">
                        <label for="career_recommendation">Catatan Rekomendasi Karier</label>
                        <textarea
                            id="career_recommendation"
                            name="career_recommendation"
                            class="as-control"
                            rows="3"
                            placeholder="Jelaskan rekomendasi bidang pekerjaan atau profesi serta saran langkah lanjutan..."
                            {{ $submission->isPublished() ? 'disabled' : '' }}
                        >{{ old('career_recommendation', $currentEvaluation?->career_recommendation) }}</textarea>
                        @error('career_recommendation')
                            <p class="as-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    @if (! $submission->isPublished())
                        <div class="as-form-footer">
                            <button type="submit" class="sa-button sa-button--primary">
                                <x-app.icon name="check" />
                                <span>Simpan Evaluasi</span>
                            </button>
                        </div>
                    @endif
                </form>
            </section>

            @if (! $submission->isPublished())
                <section class="sa-overview-card" aria-labelledby="assessor-revision-heading">
                    <h2 id="assessor-revision-heading" style="margin: 0 0 6px; font-size: 16px; color: #9c342a;">
                        Permintaan Revisi Data
                    </h2>
                    <p style="margin: 0 0 16px; font-size: 12.5px; color: var(--muted);">
                        Jika jawaban Career Assessment atau data akademik/KHS mahasiswa perlu diperbaiki, kirimkan permintaan revisi disertai alasan.
                    </p>

                    <form method="POST" action="{{ route('assessor.submissions.revision.store', $submission) }}">
                        @csrf

                        <div class="as-field-group">
                            <label for="revision_notes">Catatan / Alasan Revisi <span class="as-required">*</span></label>
                            <textarea
                                id="revision_notes"
                                name="revision_notes"
                                class="as-control"
                                rows="3"
                                placeholder="Tuliskan bagian data yang harus diperbaiki oleh mahasiswa..."
                                required
                            >{{ old('revision_notes', $submission->revision_notes) }}</textarea>
                            @error('revision_notes')
                                <p class="as-field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="as-form-footer">
                            <button type="submit" class="sa-button as-button-danger">
                                Minta Revisi (Revision Required)
                            </button>
                        </div>
                    </form>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
