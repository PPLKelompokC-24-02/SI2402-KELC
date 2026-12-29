@extends('layouts.app')
@section('title', 'Monitoring Hasil Career Assessment — Career Compass')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/professions.css') }}?v={{ filemtime(public_path('css/professions.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/assessment.css') }}?v={{ filemtime(public_path('css/assessment.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-assessment-results.css') }}?v={{ filemtime(public_path('css/admin-assessment-results.css')) }}">
    <script src="{{ asset('js/admin-assessment-results.js') }}?v={{ filemtime(public_path('js/admin-assessment-results.js')) }}" defer></script>
@endpush

@section('content')
<div class="profession-page assessment-page admin-results-page"
    data-admin-results="index"
    data-results-url="{{ route('api.admin.assessment.results.index', absolute: false) }}"
    data-detail-base-url="{{ route('admin.assessments.index', absolute: false) }}">

    <p class="profession-eyebrow">ADMINISTRASI</p>
    <div class="profession-heading">
        <div>
            <h1>Monitoring Hasil Career Assessment</h1>
            <p>Pantau hasil evaluasi Career Assessment mahasiswa yang telah dipublikasikan oleh Assessor.</p>
        </div>
    </div>

    <section class="profession-list-card" aria-label="Daftar hasil evaluasi Career Assessment berstatus Published">
        <form class="profession-filters admin-results-filters" method="GET" action="{{ route('admin.assessments.index') }}" data-filters>
            <div class="search-field">
                <label class="sr-only" for="keyword">Cari nama atau email mahasiswa</label>
                <x-app.icon name="search" />
                <input
                    class="form-control"
                    id="keyword"
                    type="search"
                    name="keyword"
                    value="{{ request('keyword') }}"
                    placeholder="Cari nama atau email mahasiswa…"
                    maxlength="150"
                >
            </div>

            <div>
                <label class="sr-only" for="sort-filter">Urutkan tanggal publikasi</label>
                <select class="form-control" id="sort-filter" name="sort">
                    <option value="newest" @selected(request('sort', 'newest') === 'newest')>Terbaru Dipublikasikan</option>
                    <option value="oldest" @selected(request('sort') === 'oldest')>Terlama Dipublikasikan</option>
                </select>
            </div>

            <button class="button button--outline" type="submit">Terapkan</button>
            <a class="text-link" href="{{ route('admin.assessments.index') }}" data-reset hidden>Reset</a>
        </form>

        <p class="assessment-loading" role="status" data-loading>Memuat hasil evaluasi Career Assessment…</p>

        <div class="profession-notice profession-notice--error admin-results-error" data-read-error hidden>
            <p role="alert" data-read-message></p>
            <button class="text-link" type="button" data-refresh>Muat ulang halaman</button>
        </div>

        <noscript>
            <p class="profession-notice profession-notice--error" role="alert">Aktifkan JavaScript untuk melihat Monitoring Hasil Career Assessment.</p>
        </noscript>

        <div class="profession-empty" data-empty hidden>
            <x-app.icon name="monitor" />
            <h2 data-empty-title></h2>
            <p data-empty-description></p>
        </div>

        <div data-results hidden>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel hasil evaluasi Career Assessment mahasiswa, geser untuk melihat semua kolom">
                <table class="profession-table admin-results-table">
                    <caption class="sr-only">Daftar mahasiswa yang memiliki hasil evaluasi Career Assessment berstatus Published</caption>
                    <thead>
                        <tr>
                            <th scope="col">No.</th>
                            <th scope="col">Nama Mahasiswa</th>
                            <th scope="col">Email Mahasiswa</th>
                            <th scope="col">Assessor</th>
                            <th scope="col">Tanggal Publikasi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-rows></tbody>
                </table>
            </div>

            <div class="profession-pagination">
                <span data-result-count></span>
                <nav aria-label="Pagination hasil evaluasi Career Assessment">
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
            <th scope="row">
                <a class="profession-name" data-student-name></a>
            </th>
            <td data-student-email></td>
            <td data-assessor-name></td>
            <td class="date-cell" data-published-at></td>
            <td>
                <span class="profession-status profession-status--published" data-status>
                    <span aria-hidden="true"></span>
                    Published
                </span>
            </td>
            <td>
                <div class="row-actions">
                    <a class="text-link" data-show>Lihat Detail</a>
                </div>
            </td>
        </tr>
    </template>
</div>
@endsection
