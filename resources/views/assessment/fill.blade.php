@extends('layouts.app')
@section('title', 'Career Assessment — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/student-assessment.css') }}?v={{ filemtime(public_path('css/student-assessment.css')) }}">
    <script src="{{ asset('js/student-assessment.js') }}?v={{ filemtime(public_path('js/student-assessment.js')) }}" defer></script>
@endpush

@section('content')
<div class="sa-page"
     @if ($draft)
         data-student-assessment
         data-draft-id="{{ $draft->id }}"
         data-upsert-url="{{ route('assessment.drafts.answers.upsert', $draft, false) }}"
         data-save-url="{{ route('assessment.drafts.save', $draft, false) }}"
     @endif>

    <a class="sa-back-link" href="{{ route('assessment.index') }}">
        <x-app.icon name="back" />
        <span>Kembali ke Career Assessment</span>
    </a>

    <div id="sa-toast-container" class="sa-toast-container" aria-live="polite" aria-atomic="true">
        @if (session('status'))
            <div class="sa-toast sa-toast--success" role="status" data-server-toast>
                <span class="sa-toast-icon" aria-hidden="true"><x-app.icon name="check" /></span>
                <span class="sa-toast-text">{{ session('status') }}</span>
                <button type="button" class="sa-toast-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi">&times;</button>
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="sa-notice sa-notice--error" role="alert">
            <x-app.icon name="close" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @if ($draft?->isRevisionRequired() && filled($draft->revision_notes))
        <div class="sa-notice sa-notice--warning" role="status">
            <x-app.icon name="assessment" />
            <div>
                <strong>Permintaan Revisi (Revision Required)</strong>
                <p style="margin: 4px 0 0;">Catatan revisi dari Assessor: <em>{{ $draft->revision_notes }}</em></p>
            </div>
        </div>
    @endif

    <header class="sa-header">
        <div class="sa-header-copy">
            <p class="sa-eyebrow">CAREER ASSESSMENT</p>
            <h1>Career Assessment</h1>
            <p class="sa-header-desc">
                Pilih jawaban yang paling menggambarkan kecenderunganmu pada setiap pernyataan. Jawaban otomatis disimpan ke draft.
            </p>
            @if ($totalQuestions > 0)
                @php
                    $statusText = match ($draft?->status) {
                        \App\Models\AssessmentDraft::STATUS_REVISION_REQUIRED => 'Revision Required',
                        \App\Models\AssessmentDraft::STATUS_UNDER_REVIEW => 'Under Review',
                        \App\Models\AssessmentDraft::STATUS_PUBLISHED => 'Published',
                        \App\Models\AssessmentDraft::STATUS_DRAFT => 'Draft',
                        default => 'Draft',
                    };
                    $statusPillClass = match ($draft?->status) {
                        \App\Models\AssessmentDraft::STATUS_REVISION_REQUIRED => 'sa-status-pill--revision',
                        \App\Models\AssessmentDraft::STATUS_UNDER_REVIEW => 'sa-status-pill--review',
                        \App\Models\AssessmentDraft::STATUS_PUBLISHED => 'sa-status-pill--saved',
                        default => 'sa-status-pill--draft',
                    };
                @endphp
                <div class="sa-header-meta">
                    <span class="sa-meta-pill">{{ $totalQuestions }} Pertanyaan</span>
                    <span class="sa-status-pill {{ $statusPillClass }}">
                        {{ $statusText }}
                    </span>
                </div>
            @endif
        </div>

        @if ($totalQuestions > 0 && $draft)
            <div class="sa-save-meta">
                <div class="sa-save-status {{ $draft->last_saved_at ? 'is-saved' : '' }}" data-save-status role="status" aria-live="polite">
                    <span class="sa-save-status-dot" aria-hidden="true"></span>
                    <span data-save-status-text>{{ $draft->last_saved_at ? 'Draft tersimpan' : 'Belum disimpan' }}</span>
                    <button type="button" class="sa-retry-btn" data-retry-save hidden>Coba lagi</button>
                </div>
                <p class="sa-last-saved" data-last-saved>
                    {{ $lastSavedLabel ? 'Terakhir disimpan: '.$lastSavedLabel : 'Belum ada penyimpanan' }}
                </p>
            </div>
        @endif
    </header>

    @if ($totalQuestions === 0 || ! $currentQuestion)
        <section class="sa-empty-card" aria-labelledby="empty-questions-title">
            <span class="sa-empty-icon"><x-app.icon name="assessment" /></span>
            <h2 id="empty-questions-title">Belum ada pertanyaan asesmen aktif</h2>
            <p>Bank soal belum memiliki pernyataan yang aktif saat ini. Silakan kembali ke halaman utama Career Assessment.</p>
            <a class="sa-button sa-button--outline" href="{{ route('assessment.index') }}">Kembali ke Career Assessment</a>
        </section>
    @else
        <!-- B. Progress Indicator -->
        <section class="sa-progress-card" aria-label="Progres pengisian asesmen">
            <div class="sa-progress-top">
                <span class="sa-question-position" data-question-position>
                    Question {{ $currentIndex + 1 }} of {{ $totalQuestions }}
                </span>
                <span class="sa-answered-summary" data-answered-summary>
                    {{ $answeredCount }} of {{ $totalQuestions }} answered ({{ $progressPercent }}%)
                </span>
            </div>

            <div class="sa-progress-track"
                 data-progress-bar
                 role="progressbar"
                 aria-valuenow="{{ $progressPercent }}"
                 aria-valuemin="0"
                 aria-valuemax="100"
                 aria-label="Persentase pertanyaan terjawab">
                <div class="sa-progress-fill" data-progress-fill style="width: {{ $progressPercent }}%;"></div>
            </div>

            <details class="sa-question-map">
                <summary>
                    <span>Lihat navigasi nomor pertanyaan</span>
                    <x-app.icon name="chevron" />
                </summary>
                <div class="sa-question-pills" role="navigation" aria-label="Daftar nomor pertanyaan">
                    @foreach ($questions as $idx => $q)
                        <a href="{{ route('assessment.fill', ['question' => $idx + 1]) }}"
                           class="sa-q-pill {{ $idx === $currentIndex ? 'is-current' : '' }} {{ array_key_exists($q->id, $answersMap) ? 'is-answered' : '' }}"
                           data-jump-index="{{ $idx }}"
                           @if ($idx === $currentIndex) aria-current="step" @endif>
                            {{ $idx + 1 }}
                        </a>
                    @endforeach
                </div>
            </details>
        </section>

        <!-- C. Question Card + D. Navigation Controls -->
        <form method="POST" action="{{ route('assessment.drafts.save', $draft) }}" data-assessment-form>
            @csrf
            <input type="hidden" name="assessment_question_id" value="{{ $currentQuestion->id }}" data-hidden-question-id>
            <input type="hidden" name="question" value="{{ $currentIndex + 1 }}" data-hidden-question-pos>

            <article class="sa-question-card" data-question-card aria-labelledby="question-statement">
                <div class="sa-question-meta">
                    <div class="sa-question-number-group">
                        <span class="sa-question-badge" data-question-badge>Question {{ $currentIndex + 1 }}</span>
                        <span class="sa-question-code" data-question-code>{{ $currentQuestion->code }}</span>
                    </div>
                    <span class="sa-category-badge" data-question-category>
                        {{ $currentQuestion->category?->name ?? 'Umum' }}
                    </span>
                </div>

                <h2 class="sa-question-statement" id="question-statement" data-question-statement>
                    {{ $currentQuestion->statement }}
                </h2>

                @php
                    $selectedOptionId = $answersMap[$currentQuestion->id] ?? null;
                @endphp

                <fieldset class="sa-options-fieldset">
                    <legend class="sr-only">Pilihan jawaban untuk pertanyaan {{ $currentIndex + 1 }}</legend>
                    <div class="sa-options-list" data-options-list>
                        @foreach ($currentQuestion->options as $option)
                            @php
                                $isSelected = $selectedOptionId === $option->id;
                            @endphp
                            <label class="sa-option-item {{ $isSelected ? 'is-selected' : '' }}">
                                <input type="radio"
                                       name="assessment_option_id"
                                       value="{{ $option->id }}"
                                       class="sa-option-radio"
                                       @checked($isSelected)>
                                <span class="sa-option-scale" aria-hidden="true">{{ $option->value }}</span>
                                <span class="sa-option-label">{{ $option->label }}</span>
                                <span class="sa-option-check" aria-hidden="true"><x-app.icon name="check" /></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="sa-nav-footer">
                    <button type="submit"
                            name="intent"
                            value="prev"
                            class="sa-button sa-button--outline"
                            data-prev-btn
                            @disabled($currentIndex === 0)
                            aria-disabled="{{ $currentIndex === 0 ? 'true' : 'false' }}">
                        <x-app.icon name="back" />
                        <span>Previous</span>
                    </button>

                    <div class="sa-nav-right">
                        <button type="submit"
                                name="intent"
                                value="save"
                                class="sa-button sa-button--outline"
                                data-save-draft-btn>
                            <span>Save Draft</span>
                        </button>

                        <button type="submit"
                                name="intent"
                                value="next"
                                class="sa-button sa-button--primary"
                                data-next-btn
                                @disabled($currentIndex >= $totalQuestions - 1)
                                aria-disabled="{{ $currentIndex >= $totalQuestions - 1 ? 'true' : 'false' }}">
                            <span>Next</span>
                            <x-arrow />
                        </button>
                    </div>
                </div>
            </article>
        </form>

        @php
            $assessmentState = [
                'currentIndex' => $currentIndex,
                'answers' => $answersMap,
                'questions' => $questionsPayload,
            ];
        @endphp
        <script type="application/json" id="assessment-state">{!! json_encode($assessmentState, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
    @endif
</div>
@endsection
