@extends('layouts.app')
@section('title', 'Manajemen Career Assessment — Career Compass')
@include('admin.assessment.partials.assets')

@section('content')
<div class="profession-page assessment-page" data-assessment="index"
    data-questions-url="{{ route('api.admin.assessment.questions.index', absolute: false) }}"
    data-categories-url="{{ route('api.admin.assessment.categories', absolute: false) }}">
    <div class="profession-heading">
        <div>
            <h1>Manajemen Career Assessment</h1>
            <p>Kelola pernyataan assessment dan kategori bidang karier yang digunakan dalam Career Compass.</p>
        </div>
        <a class="button button--primary" href="{{ route('admin.questions.create') }}"><x-app.icon name="plus" /> Tambah Soal</a>
    </div>

    <p class="profession-notice profession-notice--success" role="status" data-success hidden></p>
    <p class="profession-notice profession-notice--error" role="alert" data-write-error hidden></p>

    <section class="profession-list-card" aria-label="Daftar soal assessment">
        <form class="profession-filters assessment-filters" method="GET" action="{{ route('admin.questions.index') }}" data-filters>
            <div class="search-field">
                <label class="sr-only" for="keyword">Cari kode soal atau pernyataan</label>
                <x-app.icon name="search" />
                <input class="form-control" id="keyword" type="search" name="keyword" placeholder="Cari kode atau pernyataan…" maxlength="150">
            </div>
            <div>
                <label class="sr-only" for="category-filter">Filter kategori</label>
                <select class="form-control" id="category-filter" name="assessment_category_id" disabled><option value="">Semua kategori</option></select>
            </div>
            <div>
                <label class="sr-only" for="status-filter">Filter status</label>
                <select class="form-control" id="status-filter" name="status">
                    <option value="">Semua status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>
            <button class="button button--outline" type="submit">Terapkan</button>
            <a class="text-link" href="{{ route('admin.questions.index') }}" data-reset hidden>Reset</a>
        </form>

        @include('admin.assessment.partials.feedback', ['loadingText' => 'Memuat daftar soal…'])

        <div class="profession-empty" data-empty hidden>
            <x-app.icon name="assessment" />
            <h2 data-empty-title></h2>
            <p data-empty-description></p>
        </div>

        <div data-results hidden>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel soal assessment, geser untuk melihat semua kolom">
                <table class="profession-table assessment-table">
                    <caption class="sr-only">Daftar soal assessment aktif dan nonaktif</caption>
                    <thead>
                        <tr>
                            <th scope="col">No.</th>
                            <th scope="col">Kode Soal</th>
                            <th scope="col">Pernyataan</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Jumlah Pilihan</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-rows></tbody>
                </table>
            </div>
            <div class="profession-pagination">
                <span data-result-count></span>
                <nav aria-label="Pagination soal assessment">
                    <a class="button button--small button--outline" data-previous>Sebelumnya</a>
                    <span data-page-count></span>
                    <a class="button button--small button--outline" data-next>Berikutnya</a>
                </nav>
            </div>
        </div>
    </section>

    <template data-row-template>
        <tr>
            <td data-number></td>
            <th scope="row"><a class="profession-name" data-code></a></th>
            <td class="assessment-statement-cell" data-statement></td>
            <td data-category></td>
            <td data-option-count></td>
            <td><span class="profession-status" data-status></span></td>
            <td>
                <div class="row-actions">
                    <a class="text-link" data-show>Detail</a>
                    <a class="text-link" data-edit>Edit</a>
                    <button class="text-link text-link--muted" type="button" data-change-status></button>
                </div>
            </td>
        </tr>
    </template>

    <dialog class="confirm-dialog" data-status-dialog aria-labelledby="assessment-confirm-title" aria-describedby="assessment-confirm-description">
        <h2 id="assessment-confirm-title" data-confirm-title></h2>
        <p id="assessment-confirm-description" data-confirm-description></p>
        <div class="dialog-actions">
            <button class="button button--outline" type="button" data-cancel-status autofocus>Batal</button>
            <button class="button button--primary" type="button" data-confirm-status></button>
        </div>
    </dialog>
</div>
@endsection
