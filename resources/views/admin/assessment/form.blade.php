@extends('layouts.app')
@php
    $editing = $questionId !== null;
    $title = $editing ? 'Edit Soal Assessment' : 'Tambah Soal Assessment';
    $listUrl = route('admin.questions.index', absolute: false);
@endphp
@section('title', $title.' — Career Compass')
@include('admin.assessment.partials.assets')

@section('content')
<div class="profession-page assessment-page assessment-editor" data-assessment="form"
    data-list-url="{{ $listUrl }}"
    data-question-url="{{ $editing ? route('api.admin.assessment.questions.show', $questionId, false) : route('api.admin.assessment.questions.store', absolute: false) }}"
    data-categories-url="{{ route('api.admin.assessment.categories', absolute: false) }}"
    data-method="{{ $editing ? 'PUT' : 'POST' }}">
    <a class="back-link" href="{{ $listUrl }}">← Kembali ke Daftar Soal</a>
    <div class="profession-heading"><div><h1>{{ $title }}</h1></div></div>

    @include('admin.assessment.partials.feedback', ['loadingText' => $editing ? 'Memuat data soal…' : 'Memuat kategori assessment…'])
    <div class="profession-notice profession-notice--error" role="alert" data-form-error tabindex="-1" hidden></div>

    <form method="POST" data-editor hidden>
        <fieldset class="assessment-fields" data-fields>
            <legend class="sr-only">Informasi soal dan skala jawaban</legend>
            <section class="editor-section" aria-labelledby="assessment-info">
                <div class="section-heading"><h2 id="assessment-info">Informasi soal</h2></div>
                <div class="editor-grid editor-grid--two">
                    <x-professions.field name="code" label="Kode Soal" required always-required maxlength="50" placeholder="ASMT-051" />
                    <x-professions.field name="assessment_category_id" label="Kategori Assessment" type="select" required always-required>
                        <option value="">Pilih kategori</option>
                    </x-professions.field>
                </div>
                <x-professions.field name="statement" label="Pernyataan" type="textarea" required always-required rows="4" maxlength="10000" />
                <x-professions.field name="is_active" label="Status Soal" type="select" required always-required>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </x-professions.field>
            </section>

            <section class="editor-section" aria-labelledby="assessment-options">
                <div class="section-heading">
                    <h2 id="assessment-options">Pilihan jawaban</h2>
                    <p>Nilai 1–5 menunjukkan tingkat persetujuan. Label tiap nilai dapat disesuaikan.</p>
                </div>
                <div class="assessment-options">
                    @foreach (['Tidak Setuju', 'Cenderung Tidak Setuju', 'Netral', 'Setuju', 'Sangat Setuju'] as $label)
                        <div class="assessment-option">
                            <span class="assessment-scale" aria-hidden="true">{{ $loop->iteration }}</span>
                            <x-professions.field :name="'option-'.$loop->iteration" :label="'Label untuk nilai '.$loop->iteration"
                                :value="$label" required always-required maxlength="150" data-option-label />
                        </div>
                    @endforeach
                </div>
            </section>
        </fieldset>

        <div class="assessment-form-actions">
            <a class="button button--outline" href="{{ $editing ? route('admin.questions.show', $questionId) : $listUrl }}">Batal</a>
            <button class="button button--primary" type="submit" data-save>{{ $editing ? 'Simpan Perubahan' : 'Simpan Soal' }}</button>
        </div>
    </form>
</div>
@endsection
