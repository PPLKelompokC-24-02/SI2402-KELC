<?php

namespace Tests\Feature;

use App\Models\ProgressChecklistItem;
use App\Models\Role;
use App\Models\StudentProgressCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test untuk US-22 — Career Progress Tracking (Mahasiswa).
 * Menguji seluruh Acceptance Criteria AC-01 sampai AC-09.
 */
class StudentCareerProgressWebTest extends TestCase
{
    use RefreshDatabase;

    private User $mahasiswa;
    private User $otherMahasiswa;
    private Role $mahasiswaRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mahasiswaRole = Role::factory()->create(['name' => 'mahasiswa']);
        $adminRole           = Role::factory()->create(['name' => 'admin']);
        Role::factory()->create(['name' => 'assessor']);

        $this->mahasiswa = User::factory()->create(['role_id' => $this->mahasiswaRole->id]);
        $this->otherMahasiswa = User::factory()->create(['role_id' => $this->mahasiswaRole->id]);

        // Seed beberapa item checklist untuk pengujian
        $this->seedChecklistItems();
    }

    // ============================================================
    //  AC-01: Sistem menampilkan daftar checklist
    // ============================================================

    /** @test */
    public function ac01_mahasiswa_can_see_progress_tracking_page(): void
    {
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertViewIs('progress.index');
    }

    /** @test */
    public function ac01_checklist_items_are_shown_on_page(): void
    {
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertSee('Mengisi dan mengirim Career Assessment');
        $response->assertSee('Melihat daftar profesi');
        $response->assertSee('Career Assessment & Academic Analysis');
    }

    /** @test */
    public function ac01_page_shows_group_names_and_descriptions(): void
    {
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertSee('Career Exploration & Career Path');
        $response->assertSee('Career Action Plan');
    }

    // ============================================================
    //  AC-02 & AC-03: Mencentang dan membatalkan centang
    // ============================================================

    /** @test */
    public function ac02_mahasiswa_can_check_an_item(): void
    {
        $item = ProgressChecklistItem::first();

        $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id))
            ->assertRedirect(route('progress.index'));

        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'         => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'    => true,
        ]);
    }

    /** @test */
    public function ac03_mahasiswa_can_uncheck_a_checked_item(): void
    {
        $item = ProgressChecklistItem::first();

        // Pertama centang
        $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id));

        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'         => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'    => true,
        ]);

        // Kemudian batal centang
        $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id));

        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'         => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'    => false,
        ]);
    }

    /** @test */
    public function ac02_toggle_via_ajax_returns_json(): void
    {
        $item = ProgressChecklistItem::first();

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->postJson(route('progress.toggle', $item->id));

        $response->assertOk()
            ->assertJsonStructure([
                'is_completed',
                'overall_pct',
                'completed_items',
                'pending_items',
                'total_items',
                'group_key',
                'group_pct',
                'group_completed',
                'group_total',
                'group_status',
            ]);

        $this->assertTrue($response->json('is_completed'));
    }

    // ============================================================
    //  AC-04: Status tersimpan di database, bukan hanya di browser
    // ============================================================

    /** @test */
    public function ac04_checked_status_persists_after_page_reload(): void
    {
        $item = ProgressChecklistItem::first();

        // Centang item
        $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id));

        // Buka halaman baru (simulasi refresh)
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        // Pastikan data ada di database
        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'         => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'    => true,
        ]);
    }

    // ============================================================
    //  AC-05: Sistem menampilkan jumlah selesai & belum selesai
    // ============================================================

    /** @test */
    public function ac05_page_shows_completed_and_pending_counts(): void
    {
        $items = ProgressChecklistItem::take(3)->get();

        // Centang 2 dari 3
        foreach ($items->take(2) as $item) {
            $this->actingAs($this->mahasiswa, 'web')
                ->post(route('progress.toggle', $item->id));
        }

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertViewHas('completedItems', 2);
        $totalItems = ProgressChecklistItem::active()->count();
        $response->assertViewHas('pendingItems', $totalItems - 2);
    }

    // ============================================================
    //  AC-06: Persentase progres dihitung dengan benar
    // ============================================================

    /** @test */
    public function ac06_overall_percentage_is_zero_when_nothing_checked(): void
    {
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertViewHas('overallPct', 0);
    }

    /** @test */
    public function ac06_overall_percentage_is_calculated_correctly(): void
    {
        $total = ProgressChecklistItem::active()->count();
        $items = ProgressChecklistItem::active()->take($total)->get();

        // Centang semua
        foreach ($items as $item) {
            StudentProgressCheck::create([
                'user_id'           => $this->mahasiswa->id,
                'checklist_item_id' => $item->id,
                'is_completed'      => true,
                'completed_at'      => now(),
            ]);
        }

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertViewHas('overallPct', 100);
    }

    /** @test */
    public function ac06_percentage_formula_is_correct(): void
    {
        $total = ProgressChecklistItem::active()->count();

        // Centang separuh
        $half = (int) floor($total / 2);
        ProgressChecklistItem::active()->take($half)->get()->each(function ($item) {
            StudentProgressCheck::create([
                'user_id'           => $this->mahasiswa->id,
                'checklist_item_id' => $item->id,
                'is_completed'      => true,
                'completed_at'      => now(),
            ]);
        });

        $expected = (int) round(($half / $total) * 100);

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertViewHas('overallPct', $expected);
    }

    // ============================================================
    //  AC-07: Ringkasan progres diperbarui ketika status berubah
    // ============================================================

    /** @test */
    public function ac07_toggle_response_includes_updated_summary(): void
    {
        $item = ProgressChecklistItem::first();

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->postJson(route('progress.toggle', $item->id));

        $response->assertOk();
        // Setelah toggle pertama, completed = 1
        $this->assertEquals(1, $response->json('completed_items'));

        $total = ProgressChecklistItem::active()->count();
        $this->assertEquals($total - 1, $response->json('pending_items'));
        $this->assertIsInt($response->json('overall_pct'));
        $this->assertIsInt($response->json('group_pct'));
    }

    // ============================================================
    //  AC-08: Mahasiswa hanya dapat mengelola checklist miliknya
    // ============================================================

    /** @test */
    public function ac08_mahasiswa_cannot_view_others_checks(): void
    {
        $item = ProgressChecklistItem::first();

        // Mahasiswa lain centang item
        StudentProgressCheck::create([
            'user_id'           => $this->otherMahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'      => true,
            'completed_at'      => now(),
        ]);

        // Mahasiswa pertama buka halaman, harusnya lihat 0 completed miliknya
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertOk();
        $response->assertViewHas('completedItems', 0);
    }

    /** @test */
    public function ac08_mahasiswa_cannot_toggle_others_check_via_policy(): void
    {
        $item = ProgressChecklistItem::first();

        // Buat record milik mahasiswa lain dulu
        $otherCheck = StudentProgressCheck::create([
            'user_id'           => $this->otherMahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'      => true,
            'completed_at'      => now(),
        ]);

        // Mahasiswa pertama toggle item — ini seharusnya membuat record baru untuk dirinya
        // bukan mengubah record milik mahasiswa lain
        $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id));

        // Pastikan record mahasiswa lain tidak berubah
        $this->assertDatabaseHas('student_progress_checks', [
            'id'           => $otherCheck->id,
            'user_id'      => $this->otherMahasiswa->id,
            'is_completed' => true,
        ]);

        // Pastikan record mahasiswa pertama adalah baru & berbeda
        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'           => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'      => true,
        ]);
    }

    /** @test */
    public function ac08_guest_cannot_access_progress_page(): void
    {
        $this->get(route('progress.index'))
            ->assertRedirect(route('login'));
    }

    /** @test */
    public function ac08_guest_cannot_toggle_items(): void
    {
        $item = ProgressChecklistItem::first();

        $this->post(route('progress.toggle', $item->id))
            ->assertRedirect(route('login'));
    }

    // ============================================================
    //  AC-09: Tidak ada verifikasi otomatis
    // ============================================================

    /** @test */
    public function ac09_toggle_does_not_require_proof_or_verification(): void
    {
        $item = ProgressChecklistItem::first();

        // Cukup POST tanpa payload apapun (tidak ada bukti/sertifikat)
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->postJson(route('progress.toggle', $item->id));

        $response->assertOk();
        $this->assertDatabaseHas('student_progress_checks', [
            'user_id'         => $this->mahasiswa->id,
            'checklist_item_id' => $item->id,
            'is_completed'    => true,
        ]);
    }

    /** @test */
    public function ac09_no_additional_fields_required_for_toggle(): void
    {
        $item = ProgressChecklistItem::first();

        // POST tanpa body — harus tetap sukses
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->post(route('progress.toggle', $item->id), []);

        $response->assertRedirect(route('progress.index'));
    }

    // ============================================================
    //  Kondisi tambahan: seluruh centang / sebagian / nol
    // ============================================================

    /** @test */
    public function when_all_items_checked_percentage_is_100(): void
    {
        ProgressChecklistItem::active()->get()->each(function ($item) {
            StudentProgressCheck::create([
                'user_id'           => $this->mahasiswa->id,
                'checklist_item_id' => $item->id,
                'is_completed'      => true,
                'completed_at'      => now(),
            ]);
        });

        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertViewHas('overallPct', 100);
        $total = ProgressChecklistItem::active()->count();
        $response->assertViewHas('completedItems', $total);
        $response->assertViewHas('pendingItems', 0);
    }

    /** @test */
    public function when_no_items_checked_percentage_is_zero(): void
    {
        $response = $this->actingAs($this->mahasiswa, 'web')
            ->get(route('progress.index'));

        $response->assertViewHas('overallPct', 0);
        $response->assertViewHas('completedItems', 0);
    }

    /** @test */
    public function unique_constraint_prevents_duplicate_checks(): void
    {
        $item = ProgressChecklistItem::first();

        // Toggle 2x
        $this->actingAs($this->mahasiswa, 'web')->post(route('progress.toggle', $item->id));
        $this->actingAs($this->mahasiswa, 'web')->post(route('progress.toggle', $item->id));

        // Harus hanya ada 1 record di database
        $this->assertEquals(
            1,
            StudentProgressCheck::where('user_id', $this->mahasiswa->id)
                ->where('checklist_item_id', $item->id)
                ->count()
        );
    }

    // ============================================================
    //  Helper
    // ============================================================

    private function seedChecklistItems(): void
    {
        $this->artisan('db:seed', ['--class' => 'ProgressChecklistSeeder'])->run();
    }
}
