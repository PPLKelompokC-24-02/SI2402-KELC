@extends('layouts.app')
@section('title', 'Detail Soal Assessment — Career Compass')
@include('admin.assessment.partials.assets')

@section('content')
<div class="profession-page assessment-page assessment-editor" data-assessment="show"
    data-question-url="{{ route('api.admin.assessment.questions.show', $questionId, false) }}">
    <a class="back-link" href="{{ route('admin.questions.index') }}">← Kembali ke Daftar Soal</a>
    <div class="profession-heading">
        <div><h1>Detail Soal Assessment</h1></div>
        <a class="button button--primary" href="{{ route('admin.questions.edit', $questionId) }}" data-edit hidden>Edit</a>
    </div>

    @include('admin.assessment.partials.feedback', ['loadingText' => 'Memuat detail soal…'])

    <div data-detail hidden>
        <section class="editor-section" aria-labelledby="assessment-statement">
            <div class="assessment-detail-code">
                <span class="profession-name" data-code></span>
                <span class="profession-status" data-status></span>
            </div>
            <h2 id="assessment-statement">Pernyataan</h2>
            <p class="detail-description assessment-detail-statement" data-statement></p>
            <dl class="detail-facts assessment-detail-facts">
                <div><dt>Kategori Assessment</dt><dd data-category></dd></div>
                <div><dt>Tanggal Dibuat</dt><dd><time data-created></time></dd></div>
                <div><dt>Tanggal Diperbarui</dt><dd><time data-updated></time></dd></div>
            </dl>
        </section>

        <section class="editor-section" aria-labelledby="assessment-options">
            <h2 id="assessment-options">Pilihan jawaban</h2>
            <ol class="assessment-options assessment-options--detail" data-options></ol>
            <template data-option-template><li class="assessment-option"><span class="assessment-scale" data-value></span><span data-label></span></li></template>
        </section>
    </div>
</div>
@endsection
