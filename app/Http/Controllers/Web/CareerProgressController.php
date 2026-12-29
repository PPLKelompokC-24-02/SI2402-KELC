<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ProgressChecklistItem;
use App\Models\StudentProgressCheck;
use App\Support\AppLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Controller Career Progress Tracking untuk Mahasiswa (US-22).
 *
 * AC-01: index() — menampilkan daftar checklist.
 * AC-02/03: toggle() — mencentang dan membatalkan centang.
 * AC-04: Data disimpan per akun di database (bukan localStorage).
 * AC-05/06/07: Perhitungan jumlah & persentase dikembalikan ke view.
 * AC-08: Otorisasi backend — mahasiswa hanya mengelola data miliknya.
 * AC-09: Tidak ada verifikasi otomatis, hanya toggle status.
 */
class CareerProgressController extends Controller
{
    /**
     * AC-01: Halaman daftar checklist dan ringkasan progres.
     */
    public function index(Request $request): View
    {
        $user = $request->user('web');

        // Ambil semua item aktif, terurut per kelompok
        $allItems = ProgressChecklistItem::active()
            ->ordered()
            ->get();

        // Ambil semua status centang milik mahasiswa ini saja (AC-08)
        $userChecks = StudentProgressCheck::where('user_id', $user->id)
            ->whereIn('checklist_item_id', $allItems->pluck('id'))
            ->get()
            ->keyBy('checklist_item_id');

        // Kelompokkan item berdasarkan group_key untuk tampilan per-fitur
        $groups = $allItems->groupBy('group_key')->map(function ($items, $groupKey) use ($userChecks) {
            $totalInGroup    = $items->count();
            $completedInGroup = $items->filter(
                fn ($item) => isset($userChecks[$item->id]) && $userChecks[$item->id]->is_completed
            )->count();

            $groupPct = $totalInGroup > 0
                ? (int) round(($completedInGroup / $totalInGroup) * 100)
                : 0;

            $groupMeta = ProgressChecklistItem::GROUPS[$groupKey] ?? [
                'label'       => $groupKey,
                'description' => '',
                'order'       => 99,
            ];

            return [
                'key'         => $groupKey,
                'label'       => $groupMeta['label'],
                'description' => $groupMeta['description'],
                'order'       => $groupMeta['order'],
                'total'       => $totalInGroup,
                'completed'   => $completedInGroup,
                'percentage'  => $groupPct,
                'status'      => $groupPct === 100 ? 'Selesai' : ($groupPct > 0 ? 'Dalam Proses' : 'Belum Dimulai'),
                'items'       => $items->map(fn ($item) => [
                    'id'           => $item->id,
                    'title'        => $item->title,
                    'is_completed' => isset($userChecks[$item->id]) && $userChecks[$item->id]->is_completed,
                ]),
            ];
        })->sortBy('order')->values();

        // AC-05/06: Hitung total keseluruhan
        $totalItems     = $allItems->count();
        $completedItems = $userChecks->where('is_completed', true)->count();
        $pendingItems   = $totalItems - $completedItems;

        // AC-06: persentase = completed / total * 100 (jika total > 0)
        $overallPct = $totalItems > 0
            ? (int) round(($completedItems / $totalItems) * 100)
            : 0;

        return view('progress.index', [
            ...AppLayout::data($user),
            'groups'         => $groups,
            'totalItems'     => $totalItems,
            'completedItems' => $completedItems,
            'pendingItems'   => $pendingItems,
            'overallPct'     => $overallPct,
        ]);
    }

    /**
     * AC-02/03: Toggle status centang sebuah checklist item.
     * Mengembalikan redirect (web biasa) atau JSON (AJAX/fetch).
     * AC-08: Mahasiswa hanya boleh mengubah progress miliknya sendiri.
     * AC-09: Tidak ada verifikasi — cukup simpan status yang dipilih.
     */
    public function toggle(Request $request, ProgressChecklistItem $item): JsonResponse|RedirectResponse
    {
        abort_unless($item->is_active, 404);

        $user = $request->user('web');

        // Ambil atau buat record status untuk mahasiswa ini + item ini
        $check = StudentProgressCheck::firstOrCreate(
            ['user_id' => $user->id, 'checklist_item_id' => $item->id],
            ['is_completed' => false]
        );

        // AC-08: Verifikasi ownership di backend
        Gate::authorize('toggle', $check);

        // Toggle status
        if ($check->is_completed) {
            $check->markUncompleted();
        } else {
            $check->markCompleted();
        }

        // Hitung ulang ringkasan untuk response (AC-07)
        $totalItems     = ProgressChecklistItem::active()->count();
        $completedItems = StudentProgressCheck::where('user_id', $user->id)
            ->where('is_completed', true)
            ->whereHas('checklistItem', fn ($query) => $query->active())
            ->count();

        $overallPct = $totalItems > 0
            ? (int) round(($completedItems / $totalItems) * 100)
            : 0;

        // Hitung progres per kelompok untuk item yang baru di-toggle
        $groupItems     = ProgressChecklistItem::active()
            ->where('group_key', $item->group_key)
            ->get();
        $groupTotal     = $groupItems->count();
        $groupCompleted = StudentProgressCheck::where('user_id', $user->id)
            ->where('is_completed', true)
            ->whereIn('checklist_item_id', $groupItems->pluck('id'))
            ->count();
        $groupPct = $groupTotal > 0
            ? (int) round(($groupCompleted / $groupTotal) * 100)
            : 0;

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'is_completed'    => $check->is_completed,
                'overall_pct'     => $overallPct,
                'completed_items' => $completedItems,
                'pending_items'   => $totalItems - $completedItems,
                'total_items'     => $totalItems,
                'group_key'       => $item->group_key,
                'group_pct'       => $groupPct,
                'group_completed' => $groupCompleted,
                'group_total'     => $groupTotal,
                'group_status'    => $groupPct === 100 ? 'Selesai' : ($groupPct > 0 ? 'Dalam Proses' : 'Belum Dimulai'),
            ]);
        }

        return redirect()->route('progress.index');
    }
}
