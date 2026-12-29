@extends('layouts.app')
@section('title', 'Career Progress Tracking — Career Compass')

@push('head')
<link rel="stylesheet" href="{{ asset('css/progress.css') }}?v={{ filemtime(public_path('css/progress.css')) }}">
@endpush

@section('content')
<div class="progress-page">

    {{-- ===== PAGE HEADER ===== --}}
    <div class="progress-page-header">
        <div>
            <p class="progress-eyebrow">PENGEMBANGAN KARIER</p>
            <h1>Career Progress Tracking</h1>
            <p class="progress-subtitle">Pantau penyelesaian setiap fitur Career Compass dengan menandai aktivitas yang sudah kamu kerjakan.</p>
        </div>
    </div>

    {{-- ===== LAYOUT UTAMA: Konten + Sidebar ===== --}}
    <div class="progress-layout">

        {{-- ============ KOLOM UTAMA (kiri) ============ --}}
        <div class="progress-main">

            {{-- ===== KARTU PROGRES KESELURUHAN (AC-05, AC-06) ===== --}}
            <div class="progress-overall-card">
                <div class="progress-overall-left">
                    <h2 class="progress-overall-title">Progres Keseluruhan</h2>

                    {{-- Lingkaran Progress (AC-06) --}}
                    <div class="progress-ring-wrap">
                        <div
                            class="progress-ring"
                            role="progressbar"
                            aria-valuenow="{{ $overallPct }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Progres keseluruhan {{ $overallPct }}%"
                            style="--pct: {{ $overallPct }}"
                        >
                            <div class="progress-ring-inner">
                                <span class="progress-ring-pct">{{ $overallPct }}%</span>
                            </div>
                        </div>
                    </div>

                    {{-- Angka ringkasan (AC-05) --}}
                    <div class="progress-overall-stats">
                        <div class="progress-stat-item">
                            <span class="progress-stat-num progress-stat-num--done">{{ $completedItems }}</span>
                            <span class="progress-stat-label">Selesai</span>
                        </div>
                        <div class="progress-stat-sep" aria-hidden="true"></div>
                        <div class="progress-stat-item">
                            <span class="progress-stat-num progress-stat-num--pending">{{ $pendingItems }}</span>
                            <span class="progress-stat-label">Belum</span>
                        </div>
                        <div class="progress-stat-sep" aria-hidden="true"></div>
                        <div class="progress-stat-item">
                            <span class="progress-stat-num progress-stat-num--total">{{ $totalItems }}</span>
                            <span class="progress-stat-label">Total</span>
                        </div>
                    </div>

                    @if ($overallPct === 100)
                        <p class="progress-overall-caption" style="color: #2a7a4f;">🎉 Semua aktivitas sudah selesai!</p>
                    @elseif ($overallPct > 0)
                        <p class="progress-overall-caption">Terus lengkapi aktivitasmu.</p>
                    @else
                        <p class="progress-overall-caption">Mulai tandai aktivitas yang sudah kamu kerjakan.</p>
                    @endif
                </div>

                {{-- Dekorasi kanan --}}
                <div class="progress-overall-art" aria-hidden="true">
                    <div class="progress-overall-art-ring">
                        <x-app.icon name="progress" style="width: 52px; height: 52px; color: rgba(168,216,209,0.5); stroke-width: 1;" />
                    </div>
                </div>
            </div>

            {{-- ===== DAFTAR CHECKLIST PER KELOMPOK (AC-01, AC-02, AC-03) ===== --}}
            <div class="progress-groups" id="progress-groups">
                @forelse ($groups as $group)
                    <section
                        class="progress-group-card"
                        id="group-{{ $group['key'] }}"
                        data-group-key="{{ $group['key'] }}"
                        aria-labelledby="group-title-{{ $group['key'] }}"
                    >
                        {{-- Header kelompok --}}
                        <div class="progress-group-header">
                            <div class="progress-group-header-left">
                                <div class="progress-group-num" aria-hidden="true">{{ $loop->iteration }}</div>
                                <div class="progress-group-info">
                                    <h2 class="progress-group-title" id="group-title-{{ $group['key'] }}">
                                        {{ $group['label'] }}
                                    </h2>
                                    @if ($group['description'])
                                        <p class="progress-group-desc">{{ $group['description'] }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="progress-group-header-right">
                                <span class="progress-group-count" aria-label="{{ $group['completed'] }} dari {{ $group['total'] }} selesai">
                                    {{ $group['completed'] }}/{{ $group['total'] }}
                                </span>
                            </div>
                        </div>

                        {{-- Daftar item checklist --}}
                        <ul class="progress-checklist" aria-label="Daftar aktivitas {{ $group['label'] }}">
                            @foreach ($group['items'] as $item)
                                <li class="progress-checklist-item {{ $item['is_completed'] ? 'is-checked' : '' }}" id="item-row-{{ $item['id'] }}">
                                    <form
                                        method="POST"
                                        action="{{ route('progress.toggle', $item['id']) }}"
                                        class="progress-toggle-form"
                                        data-item-id="{{ $item['id'] }}"
                                        data-group-key="{{ $group['key'] }}"
                                    >
                                        @csrf
                                        <button
                                            type="submit"
                                            class="progress-checkbox {{ $item['is_completed'] ? 'progress-checkbox--checked' : '' }}"
                                            aria-label="{{ $item['is_completed'] ? 'Batalkan' : 'Tandai' }} aktivitas: {{ $item['title'] }}"
                                            aria-pressed="{{ $item['is_completed'] ? 'true' : 'false' }}"
                                        >
                                            @if ($item['is_completed'])
                                                <x-app.icon name="check" style="width: 14px; height: 14px;" />
                                            @endif
                                        </button>
                                    </form>
                                    <label
                                        class="progress-checklist-label {{ $item['is_completed'] ? 'progress-checklist-label--done' : '' }}"
                                        for="cb-{{ $item['id'] }}"
                                    >
                                        {{ $item['title'] }}
                                    </label>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Footer kelompok: persentase & status --}}
                        <div class="progress-group-footer">
                            <div class="progress-group-bar-wrap" aria-hidden="true">
                                <div class="progress-group-bar">
                                    <div
                                        class="progress-group-bar-fill"
                                        style="width: {{ $group['percentage'] }}%"
                                    ></div>
                                </div>
                            </div>
                            <div class="progress-group-footer-right">
                                <span class="progress-group-pct" aria-label="Progres kelompok {{ $group['percentage'] }}%">
                                    {{ $group['percentage'] }}%
                                </span>
                                <span class="progress-group-status progress-group-status--{{ Str::slug($group['status']) }}">
                                    @if ($group['status'] === 'Selesai')
                                        <x-app.icon name="check" style="width: 11px; height: 11px;" />
                                    @endif
                                    {{ $group['status'] }}
                                </span>
                            </div>
                        </div>
                    </section>
                @empty
                    <div class="progress-empty" role="status">
                        <x-app.icon name="progress" style="width: 40px; height: 40px; color: #9ab8ae;" />
                        <h3>Daftar checklist belum tersedia</h3>
                        <p>Belum ada aktivitas checklist yang dikonfigurasi. Silakan hubungi administrator.</p>
                    </div>
                @endforelse
            </div>

        </div>

        {{-- ============ SIDEBAR KANAN ============ --}}
        <aside class="progress-sidebar" aria-label="Ringkasan dan informasi tambahan">

            {{-- Ringkasan progres per fitur --}}
            <div class="progress-sidebar-card">
                <h3 class="progress-sidebar-title">Ringkasan Progres</h3>
                <ul class="progress-summary-list" aria-label="Progres per fitur">
                    @foreach ($groups as $group)
                        <li class="progress-summary-item" data-group-key="{{ $group['key'] }}">
                            <span class="progress-summary-label">{{ $group['label'] }}</span>
                            <div class="progress-summary-right">
                                <div class="progress-summary-mini-bar" aria-hidden="true">
                                    <div class="progress-summary-mini-fill" style="width: {{ $group['percentage'] }}%"></div>
                                </div>
                                <span class="progress-summary-pct">{{ $group['percentage'] }}%</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Tips --}}
            <div class="progress-sidebar-card progress-sidebar-card--tip">
                <h3 class="progress-sidebar-title">
                    <x-app.icon name="award" style="width: 15px; height: 15px; color: #b58017;" />
                    Tips
                </h3>
                <p class="progress-tip-text">
                    Lengkapi aktivitas pada setiap fitur untuk memaksimalkan persiapan kariermu. Progres ini dapat kamu perbarui kapan saja.
                </p>
            </div>

        </aside>
    </div>

</div>

{{-- ===== JAVASCRIPT: AJAX toggle tanpa reload halaman (AC-07) ===== --}}
<script>
(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let pendingUpdates = Promise.resolve();
    let updateFailed = false;

    /**
     * Perbarui ringkasan progres keseluruhan di DOM (AC-07).
     */
    function updateOverall(data) {
        // Persentase cincin
        const ring = document.querySelector('.progress-ring');
        if (ring) {
            ring.style.setProperty('--pct', data.overall_pct);
            ring.setAttribute('aria-valuenow', data.overall_pct);
            ring.setAttribute('aria-label', 'Progres keseluruhan ' + data.overall_pct + '%');
            const pctEl = ring.querySelector('.progress-ring-pct');
            if (pctEl) pctEl.textContent = data.overall_pct + '%';
        }
        // Stat numbers
        const doneEl    = document.querySelector('.progress-stat-num--done');
        const pendingEl = document.querySelector('.progress-stat-num--pending');
        if (doneEl)    doneEl.textContent    = data.completed_items;
        if (pendingEl) pendingEl.textContent = data.pending_items;
        const totalEl = document.querySelector('.progress-stat-num--total');
        if (totalEl) totalEl.textContent = data.total_items;
        const caption = document.querySelector('.progress-overall-caption');
        if (caption) {
            caption.textContent = data.overall_pct === 100
                ? '🎉 Semua aktivitas sudah selesai!'
                : data.overall_pct > 0 ? 'Terus lengkapi aktivitasmu.' : 'Mulai tandai aktivitas yang sudah kamu kerjakan.';
            caption.style.color = data.overall_pct === 100 ? '#2a7a4f' : '';
        }
    }

    /**
     * Perbarui progres satu kelompok (AC-07).
     */
    function updateGroup(data) {
        const groupEl = document.getElementById('group-' + data.group_key);
        if (!groupEl) return;

        // Hitung ulang count
        const countEl = groupEl.querySelector('.progress-group-count');
        if (countEl) {
            countEl.textContent = data.group_completed + '/' + data.group_total;
            countEl.setAttribute('aria-label', data.group_completed + ' dari ' + data.group_total + ' selesai');
        }

        // Progress bar
        const barFill = groupEl.querySelector('.progress-group-bar-fill');
        if (barFill) barFill.style.width = data.group_pct + '%';

        // Persentase text
        const pctEl = groupEl.querySelector('.progress-group-pct');
        if (pctEl) {
            pctEl.textContent = data.group_pct + '%';
            pctEl.setAttribute('aria-label', 'Progres kelompok ' + data.group_pct + '%');
        }

        // Status badge
        const statusEl = groupEl.querySelector('.progress-group-status');
        if (statusEl) {
            statusEl.className = 'progress-group-status progress-group-status--' + data.group_status.toLowerCase().replace(/\s+/g, '-');
            const checkIcon = data.group_status === 'Selesai'
                ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:11px;height:11px"><path d="m5 12 4 4L19 6"/></svg>'
                : '';
            statusEl.innerHTML = checkIcon + data.group_status;
        }

        // Ringkasan sidebar per fitur
        const summaryItem = document.querySelector(
            '.progress-summary-item[data-group-key="' + CSS.escape(data.group_key) + '"]'
        );
        if (summaryItem) {
            const summaryFill = summaryItem.querySelector('.progress-summary-mini-fill');
            const summaryPct  = summaryItem.querySelector('.progress-summary-pct');
            if (summaryFill) summaryFill.style.width = data.group_pct + '%';
            if (summaryPct)  summaryPct.textContent  = data.group_pct + '%';
        }
    }

    /**
     * Perbarui state visual checkbox item (AC-02, AC-03).
     */
    function updateItemRow(itemId, isCompleted) {
        const row = document.getElementById('item-row-' + itemId);
        if (!row) return;

        const btn   = row.querySelector('.progress-checkbox');
        const label = row.querySelector('.progress-checklist-label');

        if (isCompleted) {
            row.classList.add('is-checked');
            btn.classList.add('progress-checkbox--checked');
            btn.setAttribute('aria-pressed', 'true');
            btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:14px;height:14px"><path d="m5 12 4 4L19 6"/></svg>';
            if (label) label.classList.add('progress-checklist-label--done');
        } else {
            row.classList.remove('is-checked');
            btn.classList.remove('progress-checkbox--checked');
            btn.setAttribute('aria-pressed', 'false');
            btn.innerHTML = '';
            if (label) label.classList.remove('progress-checklist-label--done');
        }

        // Update aria-label button
        const title = label ? label.textContent.trim() : 'aktivitas';
        btn.setAttribute('aria-label', (isCompleted ? 'Batalkan' : 'Tandai') + ' aktivitas: ' + title);
    }

    /**
     * Intercept form submit dan kirim sebagai AJAX (AC-07: update tanpa reload).
     */
    document.addEventListener('submit', function (e) {
        const form = e.target.closest('.progress-toggle-form');
        if (!form) return;
        e.preventDefault();

        const itemId  = form.dataset.itemId;
        const btn     = form.querySelector('.progress-checkbox');

        if (btn.disabled || updateFailed) return;
        btn.disabled = true;

        // Proses perubahan berurutan agar respons lama tidak menimpa ringkasan terbaru.
        pendingUpdates = pendingUpdates.then(function () {
            if (updateFailed) return;
            return fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
        })
        .then(function (res) {
            if (updateFailed) return;
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (data) {
            if (updateFailed) return;
            updateItemRow(itemId, data.is_completed);
            updateOverall(data);
            updateGroup(data);
        })
        .catch(function () {
            // Toggle mungkin sudah tersimpan. Muat ulang keadaan database tanpa mengirim toggle kedua.
            updateFailed = true;
            window.location.reload();
        })
        .finally(function () {
            btn.disabled = false;
        });
    });

})();
</script>
@endsection
