<?php

namespace Tests\Feature;

use App\Models\CareerCategory;
use App\Models\Course;
use App\Models\Profession;

class AdminCourseTest extends ApiTestCase
{
    /**
     * AC-01: Admin dapat mengakses halaman formulir penambahan mata kuliah.
     */
    public function test_ac01_admin_can_view_create_course_page(): void
    {
        $response = $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.create'));

        $response->assertOk()
            ->assertSee('Tambah Mata Kuliah')
            ->assertSee('Kode Mata Kuliah')
            ->assertSee('Nama Mata Kuliah')
            ->assertSee('Bobot SKS')
            ->assertSee('Semester Penyajian')
            ->assertSee('Pemetaan Profesi Terkait');
    }

    /**
     * AC-01: Admin menambahkan data mata kuliah beserta informasi yang diperlukan.
     */
    public function test_ac01_admin_can_add_course_with_required_information(): void
    {
        $category = CareerCategory::firstOrFail();

        $payload = [
            'code' => 'SI201',
            'name' => 'Analisis dan Perancangan Sistem',
            'sks' => 4,
            'semester' => 3,
            'description' => 'Membahas pemodelan proses bisnis, UML, dan analisis kebutuhan sistem.',
            'career_category_id' => $category->id,
            'is_active' => '1',
        ];

        $response = $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), $payload);

        $response->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('courses', [
            'code' => 'SI201',
            'name' => 'Analisis dan Perancangan Sistem',
            'sks' => 4,
            'semester' => 3,
            'career_category_id' => $category->id,
            'is_active' => true,
        ]);
    }

    /**
     * AC-02: Admin dapat menghubungkan mata kuliah dengan bidang atau profesi karier yang tersedia.
     */
    public function test_ac02_admin_can_link_course_to_career_category_and_multiple_professions(): void
    {
        $category = CareerCategory::firstOrFail();
        $professions = Profession::take(2)->get();
        $this->assertCount(2, $professions);

        $payload = [
            'code' => 'SI305',
            'name' => 'Rekayasa Perangkat Lunak',
            'sks' => 3,
            'semester' => 4,
            'description' => 'Prinsip pengembangan perangkat lunak modern dan manajemen proyek.',
            'career_category_id' => $category->id,
            'profession_ids' => $professions->pluck('id')->all(),
            'is_active' => '1',
        ];

        $response = $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), $payload);

        $response->assertRedirect(route('admin.courses.index'));

        $course = Course::where('code', 'SI305')->firstOrFail();
        $this->assertEquals($category->id, $course->career_category_id);
        $this->assertCount(2, $course->professions);

        foreach ($professions as $prof) {
            $this->assertDatabaseHas('course_profession', [
                'course_id' => $course->id,
                'profession_id' => $prof->id,
            ]);
        }
    }

    /**
     * AC-03: Admin dapat melihat katalog mata kuliah dan pemetaan karier yang telah dibuat.
     */
    public function test_ac03_admin_can_view_course_catalog_with_pagination_and_mapping_info(): void
    {
        $course1 = Course::create([
            'code' => 'MK001',
            'name' => 'Algoritma dan Pemrograman',
            'sks' => 3,
            'semester' => 1,
            'is_active' => true,
        ]);

        $course2 = Course::create([
            'code' => 'MK002',
            'name' => 'Basis Data Lanjut',
            'sks' => 3,
            'semester' => 2,
            'is_active' => false,
        ]);

        $profession = Profession::firstOrFail();
        $course1->professions()->attach($profession->id);

        $response = $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index'));

        $response->assertOk()
            ->assertSee('Manajemen Mata Kuliah')
            ->assertSee('MK001')
            ->assertSee('Algoritma dan Pemrograman')
            ->assertSee('MK002')
            ->assertSee('Basis Data Lanjut')
            ->assertSee('1 profesi')
            ->assertSee('Aktif')
            ->assertSee('Nonaktif');
    }

    /**
     * AC-03: Admin dapat mencari dan memfilter mata kuliah berdasarkan kata kunci, status, kategori, dan profesi.
     */
    public function test_ac03_admin_can_search_and_filter_courses(): void
    {
        $categoryA = CareerCategory::firstOrFail();
        $categoryB = CareerCategory::skip(1)->first() ?? CareerCategory::create(['name' => 'Data AI', 'slug' => 'data-ai']);

        $profA = Profession::firstOrFail();
        $profB = Profession::skip(1)->firstOrFail();

        $c1 = Course::create([
            'code' => 'CS101',
            'name' => 'Dasar Pemrograman',
            'sks' => 3,
            'career_category_id' => $categoryA->id,
            'is_active' => true,
        ]);
        $c1->professions()->attach($profA->id);

        $c2 = Course::create([
            'code' => 'DS201',
            'name' => 'Machine Learning',
            'sks' => 4,
            'career_category_id' => $categoryB->id,
            'is_active' => false,
        ]);
        $c2->professions()->attach($profB->id);

        // Filter keyword by code
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index', ['keyword' => 'CS101']))
            ->assertOk()
            ->assertSee('Dasar Pemrograman')
            ->assertDontSee('Machine Learning');

        // Filter keyword by name
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index', ['keyword' => 'Machine']))
            ->assertOk()
            ->assertSee('Machine Learning')
            ->assertDontSee('Dasar Pemrograman');

        // Filter status: active
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee('CS101')
            ->assertDontSee('DS201');

        // Filter status: inactive
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('DS201')
            ->assertDontSee('CS101');

        // Filter profession
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.index', ['profession' => $profA->id]))
            ->assertOk()
            ->assertSee('CS101')
            ->assertDontSee('DS201');
    }

    /**
     * AC-03: Admin dapat melihat detail informasi mata kuliah dan pemetaan profesinya.
     */
    public function test_ac03_admin_can_view_course_detail_and_mapped_professions(): void
    {
        $profession = Profession::firstOrFail();
        $course = Course::create([
            'code' => 'IF301',
            'name' => 'Arsitektur Enterprise',
            'sks' => 3,
            'semester' => 5,
            'description' => 'Mempelajari kerangka kerja TOGAF dan Zachman dalam merancang TI perusahaan.',
            'is_active' => true,
        ]);
        $course->professions()->attach($profession->id);

        $response = $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.show', $course));

        $response->assertOk()
            ->assertSee('IF301')
            ->assertSee('Arsitektur Enterprise')
            ->assertSee('TOGAF')
            ->assertSee($profession->name);
    }

    /**
     * AC-04: Admin dapat mengubah informasi mata kuliah dan relasi pemetaannya.
     */
    public function test_ac04_admin_can_view_edit_page_and_update_course_and_mapped_professions(): void
    {
        $course = Course::create([
            'code' => 'OLD101',
            'name' => 'Nama Lama',
            'sks' => 2,
            'semester' => 1,
            'is_active' => true,
        ]);

        $prof1 = Profession::firstOrFail();
        $prof2 = Profession::skip(1)->firstOrFail();
        $course->professions()->attach($prof1->id);

        // Buka form edit
        $this->actingAs($this->user('admin'), 'web')
            ->get(route('admin.courses.edit', $course))
            ->assertOk()
            ->assertSee('Edit Mata Kuliah')
            ->assertSee('OLD101')
            ->assertSee('Nama Lama');

        // Update data dan ganti pemetaan profesi
        $response = $this->actingAs($this->user('admin'), 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'NEW101',
                'name' => 'Nama Baru Diperbarui',
                'sks' => 4,
                'semester' => 2,
                'description' => 'Deskripsi materi telah diperbarui.',
                'profession_ids' => [$prof2->id],
                'is_active' => '1',
            ]);

        $response->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('status');

        $course->refresh();
        $this->assertEquals('NEW101', $course->code);
        $this->assertEquals('Nama Baru Diperbarui', $course->name);
        $this->assertEquals(4, $course->sks);
        $this->assertEquals(2, $course->semester);

        // Relasi pivot ter-sync dengan benar
        $this->assertTrue($course->professions->contains($prof2));
        $this->assertFalse($course->professions->contains($prof1));
    }

    /**
     * AC-05: Admin dapat menonaktifkan atau mengaktifkan kembali mata kuliah via toggle status.
     */
    public function test_ac05_admin_can_toggle_course_status(): void
    {
        $course = Course::create([
            'code' => 'TOGGLE01',
            'name' => 'Mata Kuliah Uji Status',
            'sks' => 3,
            'is_active' => true,
        ]);

        // Nonaktifkan
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.toggle-status', $course))
            ->assertRedirect(route('admin.courses.index'));

        $this->assertFalse($course->fresh()->is_active);

        // Aktifkan kembali
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.toggle-status', $course))
            ->assertRedirect(route('admin.courses.index'));

        $this->assertTrue($course->fresh()->is_active);
    }

    /**
     * AC-05: Admin dapat menghapus data mata kuliah beserta pemetaannya tanpa merusak data master profesi.
     */
    public function test_ac05_admin_can_delete_course_and_detach_mappings_without_affecting_professions(): void
    {
        $profession = Profession::firstOrFail();
        $course = Course::create([
            'code' => 'DEL101',
            'name' => 'Mata Kuliah Dihapus',
            'sks' => 3,
            'is_active' => true,
        ]);
        $course->professions()->attach($profession->id);

        $response = $this->actingAs($this->user('admin'), 'web')
            ->delete(route('admin.courses.destroy', $course));

        $response->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('course_profession', ['course_id' => $course->id]);

        // Master profesi tidak boleh terhapus
        $this->assertDatabaseHas('professions', ['id' => $profession->id]);
    }

    /**
     * AC-05: Admin dapat memilih aksi penonaktifan saat destroy request dengan action=deactivate.
     */
    public function test_ac05_admin_can_deactivate_via_destroy_route_action_parameter(): void
    {
        $course = Course::create([
            'code' => 'DEACT01',
            'name' => 'Mata Kuliah Nonaktif Destruktif',
            'sks' => 3,
            'is_active' => true,
        ]);

        $this->actingAs($this->user('admin'), 'web')
            ->delete(route('admin.courses.destroy', ['course' => $course, 'action' => 'deactivate']))
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('status');

        $this->assertFalse($course->fresh()->is_active);
        $this->assertDatabaseHas('courses', ['id' => $course->id]);
    }

    /**
     * AC-05: Mata kuliah belum direferensikan sebelum modul US-04 tersedia,
     * dan mekanisme proteksi penghapusan fisik berjalan aman ketika hook mengembalikan true.
     */
    public function test_ac05_course_deletion_protection_for_future_academic_references(): void
    {
        $course = Course::create([
            'code' => 'PROT101',
            'name' => 'Mata Kuliah Terproteksi',
            'sks' => 3,
            'is_active' => true,
        ]);

        // Kondisi sebelum US-04: hook mengembalikan false (tidak mengakses tabel US-04 yang belum dibuat)
        $this->assertFalse($course->isReferencedInAcademics());

        // Simulasi ketika US-04 sudah aktif dan isReferencedInAcademics() mengembalikan true
        $protectedCourse = new class extends Course {
            protected $table = 'courses';

            public function isReferencedInAcademics(): bool
            {
                return true;
            }
        };
        $protectedCourse->id = $course->id;
        $protectedCourse->code = $course->code;
        $protectedCourse->name = $course->name;
        $protectedCourse->sks = $course->sks;
        $protectedCourse->is_active = true;
        $protectedCourse->exists = true;

        $this->actingAs($this->user('admin'), 'web');
        $controller = new \App\Http\Controllers\Web\Admin\CourseController();
        $response = $controller->destroy(request(), $protectedCourse);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals(route('admin.courses.index'), $response->getTargetUrl());
        $this->assertTrue(session()->has('error'));
        $this->assertDatabaseHas('courses', ['id' => $course->id]);
    }

    /**
     * Perbaikan 1: Checkbox is_active mengirim false ('0') saat tidak dicentang pada tambah dan edit.
     */
    public function test_fix01_is_active_checkbox_handles_unchecked_state_on_create_and_edit(): void
    {
        $admin = $this->user('admin');

        // Cek form create memiliki hidden input is_active=0
        $this->actingAs($admin, 'web')
            ->get(route('admin.courses.create'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="is_active" value="0">', false);

        // Tambah mata kuliah dengan status tidak aktif (checkbox tidak dicentang -> '0')
        $this->actingAs($admin, 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'INACT101',
                'name' => 'Mata Kuliah Nonaktif Awal',
                'sks' => 3,
                'is_active' => '0',
            ])
            ->assertRedirect(route('admin.courses.index'));

        $course = Course::where('code', 'INACT101')->firstOrFail();
        $this->assertFalse($course->is_active);

        // Edit menjadi aktif ('1')
        $this->actingAs($admin, 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'INACT101',
                'name' => 'Mata Kuliah Diaktifkan',
                'sks' => 3,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.courses.index'));

        $this->assertTrue($course->fresh()->is_active);

        // Edit kembali menjadi nonaktif (checkbox tidak dicentang -> '0')
        $this->actingAs($admin, 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'INACT101',
                'name' => 'Mata Kuliah Dinonaktifkan Lagi',
                'sks' => 3,
                'is_active' => '0',
            ])
            ->assertRedirect(route('admin.courses.index'));

        $this->assertFalse($course->fresh()->is_active);
    }

    /**
     * Perbaikan 2: Mapping profesi nonaktif yang sudah terhubung tetap dipertahankan,
     * terlihat pada form edit/detail, dapat dihapus jika diinginkan, dan profesi nonaktif
     * tidak ditawarkan sebagai mapping baru.
     */
    public function test_fix02_inactive_profession_mapping_is_preserved_and_not_offered_for_new_mappings(): void
    {
        $admin = $this->user('admin');
        $activeProf = Profession::where('is_active', true)->firstOrFail();

        $mappedInactiveProf = Profession::create([
            'name' => 'Profesi Nonaktif Terpetakan',
            'is_active' => false,
            'publication_status' => 'published',
        ]);

        $unmappedInactiveProf = Profession::create([
            'name' => 'Profesi Nonaktif Tidak Terpetakan',
            'is_active' => false,
            'publication_status' => 'published',
        ]);

        // 1. Form create tidak menawarkan profesi nonaktif
        $this->actingAs($admin, 'web')
            ->get(route('admin.courses.create'))
            ->assertOk()
            ->assertSee($activeProf->name)
            ->assertDontSee($mappedInactiveProf->name)
            ->assertDontSee($unmappedInactiveProf->name);

        // 2. Store menolak profesi nonaktif
        $this->actingAs($admin, 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'MAPNEW01',
                'name' => 'Uji Tolak Profesi Nonaktif',
                'sks' => 3,
                'profession_ids' => [$unmappedInactiveProf->id],
                'is_active' => '1',
            ])
            ->assertSessionHasErrors(['profession_ids.0']);

        // 3. Buat mata kuliah terhubung ke activeProf & mappedInactiveProf (simulasi profesi dinonaktifkan setelah mapping dibuat)
        $course = Course::create([
            'code' => 'MAPPRE01',
            'name' => 'Mata Kuliah Dengan Profesi Nonaktif',
            'sks' => 3,
            'is_active' => true,
        ]);
        $course->professions()->sync([$activeProf->id, $mappedInactiveProf->id]);

        // 4. Form edit tetap menampilkan profesi nonaktif yang sudah terhubung (dengan label Nonaktif),
        //    tetap menampilkan profesi aktif, dan TIDAK menampilkan profesi nonaktif yang belum terhubung.
        $this->actingAs($admin, 'web')
            ->get(route('admin.courses.edit', $course))
            ->assertOk()
            ->assertSee($activeProf->name)
            ->assertSee($mappedInactiveProf->name)
            ->assertSee('(Nonaktif)')
            ->assertDontSee($unmappedInactiveProf->name);

        // 5. Update info mata kuliah tetap mempertahankan mapping profesi nonaktif yang sudah ada
        $this->actingAs($admin, 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'MAPPRE01',
                'name' => 'Mata Kuliah Diperbarui',
                'sks' => 4,
                'profession_ids' => [$activeProf->id, $mappedInactiveProf->id],
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.courses.index'));

        $this->assertDatabaseHas('course_profession', [
            'course_id' => $course->id,
            'profession_id' => $mappedInactiveProf->id,
        ]);

        // 6. Update menolak menambahkan profesi nonaktif lain yang belum terhubung
        $this->actingAs($admin, 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'MAPPRE01',
                'name' => 'Mata Kuliah Ditolak',
                'sks' => 4,
                'profession_ids' => [$unmappedInactiveProf->id],
                'is_active' => '1',
            ])
            ->assertSessionHasErrors(['profession_ids.0']);

        // 7. Admin tetap dapat melepas mapping profesi nonaktif jika diinginkan
        $this->actingAs($admin, 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'MAPPRE01',
                'name' => 'Mata Kuliah Lepas Mapping',
                'sks' => 4,
                'profession_ids' => [$activeProf->id],
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.courses.index'));

        $this->assertDatabaseMissing('course_profession', [
            'course_id' => $course->id,
            'profession_id' => $mappedInactiveProf->id,
        ]);
    }

    /**
     * Pemeriksaan Policy & Relasi: CoursePolicy terdaftar eksplisit dan relasi model bekerja konsisten.
     */
    public function test_policy_registration_and_model_relations(): void
    {
        $admin = $this->user('admin');
        $mahasiswa = $this->user('mahasiswa');
        $assessor = $this->user('assessor');

        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($admin)->allows('manage', Course::class));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($mahasiswa)->allows('manage', Course::class));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($assessor)->allows('manage', Course::class));

        $category = CareerCategory::firstOrFail();
        $profession = Profession::firstOrFail();

        $course = Course::create([
            'code' => 'REL101',
            'name' => 'Uji Relasi',
            'sks' => 3,
            'career_category_id' => $category->id,
            'is_active' => true,
        ]);
        $course->professions()->attach($profession->id);

        $this->assertTrue($category->courses->contains($course));
        $this->assertTrue($profession->courses->contains($course));
        $this->assertEquals($category->id, $course->careerCategory->id);
    }

    /**
     * AC-06: Sistem memvalidasi data wajib dan integritas (kode, nama, sks, rentang semester).
     */
    public function test_ac06_validation_rules_enforce_required_fields_and_ranges(): void
    {
        // Data kosong
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), [])
            ->assertSessionHasErrors(['code', 'name', 'sks']);

        // SKS di luar batas (0 atau 7)
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'VAL01',
                'name' => 'Uji SKS',
                'sks' => 0,
            ])
            ->assertSessionHasErrors(['sks']);

        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'VAL01',
                'name' => 'Uji SKS',
                'sks' => 7,
            ])
            ->assertSessionHasErrors(['sks']);

        // Semester di luar batas (9)
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'VAL01',
                'name' => 'Uji Semester',
                'sks' => 3,
                'semester' => 9,
            ])
            ->assertSessionHasErrors(['semester']);
    }

    /**
     * AC-06: Sistem menjaga keunikan kode mata kuliah (unique constraint).
     */
    public function test_ac06_validation_enforces_unique_course_code(): void
    {
        Course::create([
            'code' => 'UNIQ101',
            'name' => 'Mata Kuliah A',
            'sks' => 3,
        ]);

        // Tambah baru dengan kode yang sama
        $this->actingAs($this->user('admin'), 'web')
            ->post(route('admin.courses.store'), [
                'code' => 'UNIQ101',
                'name' => 'Mata Kuliah B',
                'sks' => 3,
            ])
            ->assertSessionHasErrors(['code']);

        // Update mata kuliah yang ada dengan kode yang sama diperbolehkan (ignore self)
        $course = Course::where('code', 'UNIQ101')->firstOrFail();
        $this->actingAs($this->user('admin'), 'web')
            ->put(route('admin.courses.update', $course), [
                'code' => 'UNIQ101',
                'name' => 'Mata Kuliah A Update',
                'sks' => 3,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.courses.index'));
    }

    /**
     * Otorisasi: Pengguna selain Admin tidak dapat mengakses atau mengelola rute mata kuliah.
     */
    public function test_authorization_non_admin_cannot_access_courses_routes(): void
    {
        $course = Course::create([
            'code' => 'AUTH01',
            'name' => 'Mata Kuliah Auth',
            'sks' => 3,
        ]);

        // Guest diarahkan ke login
        $this->get(route('admin.courses.index'))->assertRedirect(route('login'));
        $this->get(route('admin.courses.create'))->assertRedirect(route('login'));
        $this->post(route('admin.courses.store'), [])->assertRedirect(route('login'));
        $this->get(route('admin.courses.show', $course))->assertRedirect(route('login'));
        $this->get(route('admin.courses.edit', $course))->assertRedirect(route('login'));
        $this->put(route('admin.courses.update', $course), [])->assertRedirect(route('login'));
        $this->delete(route('admin.courses.destroy', $course))->assertRedirect(route('login'));
        $this->post(route('admin.courses.toggle-status', $course))->assertRedirect(route('login'));

        // Mahasiswa & Assessor dilarang (403 Forbidden)
        foreach (['mahasiswa', 'assessor'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user, 'web')->get(route('admin.courses.index'))->assertForbidden();
            $this->actingAs($user, 'web')->get(route('admin.courses.create'))->assertForbidden();
            $this->actingAs($user, 'web')->post(route('admin.courses.store'), [])->assertForbidden();
            $this->actingAs($user, 'web')->get(route('admin.courses.show', $course))->assertForbidden();
            $this->actingAs($user, 'web')->get(route('admin.courses.edit', $course))->assertForbidden();
            $this->actingAs($user, 'web')->put(route('admin.courses.update', $course), [])->assertForbidden();
            $this->actingAs($user, 'web')->delete(route('admin.courses.destroy', $course))->assertForbidden();
            $this->actingAs($user, 'web')->post(route('admin.courses.toggle-status', $course))->assertForbidden();
        }
    }

    /**
     * Integrasi US-14: Mahasiswa melihat mata kuliah aktif yang terpetakan pada profesi di tab courses.
     */
    public function test_us14_student_sees_only_active_mapped_courses_on_career_detail(): void
    {
        $profession = Profession::firstOrFail();

        $activeCourse = Course::create([
            'code' => 'ACT101',
            'name' => 'Mata Kuliah Aktif Terpetakan',
            'sks' => 3,
            'semester' => 4,
            'description' => 'Mata kuliah ini aktif dan relevan untuk mahasiswa.',
            'is_active' => true,
        ]);
        $activeCourse->professions()->attach($profession->id);

        $inactiveCourse = Course::create([
            'code' => 'INACT202',
            'name' => 'Mata Kuliah Nonaktif Terpetakan',
            'sks' => 3,
            'semester' => 5,
            'description' => 'Mata kuliah ini tidak lagi aktif.',
            'is_active' => false,
        ]);
        $inactiveCourse->professions()->attach($profession->id);

        $response = $this->actingAs($this->user('mahasiswa'), 'web')
            ->get(route('careers.show', ['profession' => $profession, 'tab' => 'courses']));

        $response->assertOk()
            ->assertSee('Mata Kuliah yang Relevan')
            ->assertSee('ACT101')
            ->assertSee('Mata Kuliah Aktif Terpetakan')
            ->assertDontSee('INACT202')
            ->assertDontSee('Mata Kuliah Nonaktif Terpetakan');
    }

    /**
     * Integrasi US-14: Mahasiswa melihat graceful empty state jika belum ada mata kuliah aktif yang terpetakan.
     */
    public function test_us14_student_sees_graceful_empty_state_when_no_active_courses_mapped(): void
    {
        $profession = Profession::firstOrFail();
        $profession->courses()->detach();

        $response = $this->actingAs($this->user('mahasiswa'), 'web')
            ->get(route('careers.show', ['profession' => $profession, 'tab' => 'courses']));

        $response->assertOk()
            ->assertSee('Mata Kuliah yang Relevan')
            ->assertSee('Data belum tersedia')
            ->assertSee('Informasi mata kuliah yang relevan akan ditambahkan ketika data tersedia.');
    }
}
