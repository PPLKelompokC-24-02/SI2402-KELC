<?php

namespace Tests\Feature;

use App\Models\AssessmentDraft;
use App\Models\Course;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class StudentAcademicRecordTest extends ApiTestCase
{
    private function createStudent(string $email = 'mahasiswa.khs2@careercompass.test'): User
    {
        $role = Role::where('name', Role::MAHASISWA)->firstOrFail();

        return User::factory()->create([
            'email' => $email,
            'role_id' => $role->id,
        ]);
    }

    public function test_assessment_hub_displays_academic_profile_card_and_updates_status_when_filled(): void
    {
        $student = $this->user('mahasiswa');

        $initial = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $initial->assertOk()
            ->assertViewIs('assessment.index')
            ->assertSee('Career Assessment &amp; Academic Analysis', false)
            ->assertSee('Career Assessment')
            ->assertSee('Academic Profile &amp; KHS', false)
            ->assertSee('Enter Academic Data')
            ->assertSee('Submit for Review')
            ->assertSee('href="'.route('academic.index').'"', false);

        StudentAcademicRecord::create([
            'user_id' => $student->id,
            'semester' => 3,
            'course_code' => 'SI201',
            'course_name' => 'Analisis dan Perancangan Sistem',
            'sks' => 4,
            'grade' => 'A',
        ]);

        $updated = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $updated->assertOk()
            ->assertSee('Tersimpan')
            ->assertSee('1 Semester')
            ->assertSee('1 Mata Kuliah')
            ->assertSee('4 SKS')
            ->assertSee('Kelola Data Akademik');
    }

    public function test_student_can_open_academic_profile_and_see_empty_state(): void
    {
        $student = $this->user('mahasiswa');

        $this->actingAs($student, 'web')
            ->get(route('academic.index'))
            ->assertOk()
            ->assertViewIs('academic.index')
            ->assertSee('Academic Profile &amp; KHS', false)
            ->assertSee('Belum ada data akademik &amp; KHS tercatat', false)
            ->assertSee('0 Semester')
            ->assertSee('0 Mata Kuliah')
            ->assertSee('0 SKS');
    }

    public function test_student_can_create_view_edit_update_and_delete_manual_academic_records(): void
    {
        $student = $this->user('mahasiswa');

        // Store manual entry
        $this->actingAs($student, 'web')
            ->post(route('academic.store'), [
                'entry_mode' => 'manual',
                'semester' => 2,
                'academic_term' => '2024/2025 Genap',
                'course_code' => 'si202',
                'course_name' => 'Basis Data Relasional',
                'sks' => 3,
                'grade' => 'AB',
                'notes' => 'Praktikum SQL dan normalisasi database',
            ])
            ->assertRedirect(route('academic.index'))
            ->assertSessionHas('status');

        $record = StudentAcademicRecord::where('user_id', $student->id)->firstOrFail();
        $this->assertSame('SI202', $record->course_code);
        $this->assertSame('Basis Data Relasional', $record->course_name);
        $this->assertSame(2, $record->semester);
        $this->assertSame(3, $record->sks);
        $this->assertSame('AB', $record->grade);

        // Index displays grouped semester & summary
        $this->get(route('academic.index'))
            ->assertOk()
            ->assertSee('Semester 2')
            ->assertSee('SI202')
            ->assertSee('Basis Data Relasional')
            ->assertSee('1 Semester')
            ->assertSee('1 Mata Kuliah')
            ->assertSee('3 SKS');

        // Edit page loads
        $this->get(route('academic.edit', $record))
            ->assertOk()
            ->assertViewIs('academic.edit')
            ->assertSee('Perbarui Data Mata Kuliah &amp; Nilai KHS', false)
            ->assertSee('Basis Data Relasional');

        // Update record
        $this->put(route('academic.update', $record), [
            'entry_mode' => 'manual',
            'semester' => 3,
            'academic_term' => '2025/2026 Ganjil',
            'course_code' => 'SI302',
            'course_name' => 'Manajemen Basis Data Lanjut',
            'sks' => 4,
            'grade' => 'A',
            'notes' => 'Perbaikan nilai dan fokus data warehouse',
        ])
            ->assertRedirect(route('academic.index'))
            ->assertSessionHas('status');

        $record->refresh();
        $this->assertSame(3, $record->semester);
        $this->assertSame('SI302', $record->course_code);
        $this->assertSame('Manajemen Basis Data Lanjut', $record->course_name);
        $this->assertSame(4, $record->sks);
        $this->assertSame('A', $record->grade);

        // Filter by semester
        $this->get(route('academic.index', ['semester' => 3]))
            ->assertOk()
            ->assertSee('Manajemen Basis Data Lanjut');

        $this->get(route('academic.index', ['semester' => 1]))
            ->assertOk()
            ->assertDontSee('Manajemen Basis Data Lanjut');

        // Delete record
        $this->delete(route('academic.destroy', $record))
            ->assertRedirect(route('academic.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('student_academic_records', ['id' => $record->id]);
    }

    public function test_student_can_select_catalog_course_and_protect_course_from_admin_deletion(): void
    {
        $student = $this->user('mahasiswa');
        $admin = $this->user('admin');

        $course = Course::create([
            'code' => 'SI401',
            'name' => 'Business Intelligence & Analytics',
            'sks' => 3,
            'semester' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($student, 'web')
            ->post(route('academic.store'), [
                'entry_mode' => 'catalog',
                'semester' => 5,
                'course_id' => $course->id,
                'grade' => 'A',
            ])
            ->assertRedirect(route('academic.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('student_academic_records', [
            'user_id' => $student->id,
            'course_id' => $course->id,
            'course_code' => 'SI401',
            'course_name' => 'Business Intelligence & Analytics',
            'sks' => 3,
            'semester' => 5,
            'grade' => 'A',
        ]);

        // Course is now referenced by academic history (US-02 integration protection)
        $this->assertTrue($course->fresh()->isReferencedInAcademics());

        $this->actingAs($admin, 'web')
            ->delete(route('admin.courses.destroy', $course))
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('courses', ['id' => $course->id]);
    }

    public function test_validation_rejects_invalid_fields_and_duplicate_course_in_same_semester(): void
    {
        $student = $this->user('mahasiswa');
        $inactiveCourse = Course::create([
            'code' => 'OFF999',
            'name' => 'Mata Kuliah Nonaktif',
            'sks' => 2,
            'is_active' => false,
        ]);

        // Empty payload
        $this->actingAs($student, 'web')
            ->post(route('academic.store'), [])
            ->assertSessionHasErrors(['semester', 'course_name', 'sks', 'grade']);

        // Out of range semester, SKS, invalid grade, and inactive catalog course
        $this->post(route('academic.store'), [
            'semester' => 15,
            'sks' => 8,
            'grade' => 'Z',
            'course_id' => $inactiveCourse->id,
        ])->assertSessionHasErrors(['semester', 'sks', 'grade', 'course_id']);

        // Duplicate manual course in same semester rejected, different semester allowed
        $this->post(route('academic.store'), [
            'entry_mode' => 'manual',
            'semester' => 1,
            'course_name' => 'Pemrograman Web',
            'sks' => 3,
            'grade' => 'C',
        ])->assertRedirect(route('academic.index'));

        $this->post(route('academic.store'), [
            'entry_mode' => 'manual',
            'semester' => 1,
            'course_name' => 'pemrograman web',
            'sks' => 3,
            'grade' => 'B',
        ])->assertSessionHasErrors(['course_name']);

        // Retaking in Semester 3 is allowed
        $this->post(route('academic.store'), [
            'entry_mode' => 'manual',
            'semester' => 3,
            'course_name' => 'Pemrograman Web',
            'sks' => 3,
            'grade' => 'A',
        ])->assertRedirect(route('academic.index'))->assertSessionHasNoErrors();
    }

    #[DataProvider('nonStudentRoles')]
    public function test_authorization_blocks_guests_other_roles_and_cross_student_access(?string $role): void
    {
        $studentA = $this->user('mahasiswa');
        $studentB = $this->createStudent();

        $recordB = StudentAcademicRecord::create([
            'user_id' => $studentB->id,
            'semester' => 4,
            'course_code' => 'SI404',
            'course_name' => 'Keamanan Informasi',
            'sks' => 3,
            'grade' => 'A',
        ]);

        if ($role !== null) {
            $this->actingAs($this->user($role), 'web');
        }

        $getIndex = $this->get(route('academic.index'));
        $role === null ? $getIndex->assertRedirect(route('login')) : $getIndex->assertForbidden();

        $postStore = $this->post(route('academic.store'), []);
        $role === null ? $postStore->assertRedirect(route('login')) : $postStore->assertForbidden();

        $getEdit = $this->get(route('academic.edit', $recordB));
        $role === null ? $getEdit->assertRedirect(route('login')) : $getEdit->assertForbidden();

        $putUpdate = $this->put(route('academic.update', $recordB), []);
        $role === null ? $putUpdate->assertRedirect(route('login')) : $putUpdate->assertForbidden();

        $delDestroy = $this->delete(route('academic.destroy', $recordB));
        $role === null ? $delDestroy->assertRedirect(route('login')) : $delDestroy->assertForbidden();

        // Cross-student IDOR check: Student A cannot see or modify Student B's record
        $this->actingAs($studentA, 'web')
            ->get(route('academic.index'))
            ->assertOk()
            ->assertDontSee('Keamanan Informasi');

        $this->actingAs($studentA, 'web')->get(route('academic.edit', $recordB))->assertForbidden();
        $this->actingAs($studentA, 'web')->put(route('academic.update', $recordB), [
            'semester' => 4,
            'course_name' => 'Hacked',
            'sks' => 3,
            'grade' => 'E',
        ])->assertForbidden();
        $this->actingAs($studentA, 'web')->delete(route('academic.destroy', $recordB))->assertForbidden();

        $this->assertDatabaseHas('student_academic_records', [
            'id' => $recordB->id,
            'course_name' => 'Keamanan Informasi',
            'grade' => 'A',
        ]);
    }

    public static function nonStudentRoles(): array
    {
        return [[null], ['admin'], ['assessor']];
    }

    public function test_academic_records_are_locked_when_submission_is_under_review(): void
    {
        $student = $this->user('mahasiswa');
        $record = StudentAcademicRecord::create([
            'user_id' => $student->id,
            'semester' => 2,
            'course_name' => 'Statistika Bisnis',
            'sks' => 3,
            'grade' => 'B',
        ]);

        AssessmentDraft::create([
            'user_id' => $student->id,
            'status' => 'UNDER_REVIEW',
        ]);

        $this->actingAs($student, 'web')
            ->get(route('academic.index'))
            ->assertOk()
            ->assertSee('Under Review')
            ->assertDontSee('Simpan Data KHS');

        $this->post(route('academic.store'), [
            'semester' => 2,
            'course_name' => 'Tambahan Saat Review',
            'sks' => 3,
            'grade' => 'A',
        ])->assertRedirect(route('academic.index'))->assertSessionHas('error');

        $this->put(route('academic.update', $record), [
            'semester' => 2,
            'course_name' => 'Diubah Saat Review',
            'sks' => 3,
            'grade' => 'A',
        ])->assertRedirect(route('academic.index'))->assertSessionHas('error');

        $this->delete(route('academic.destroy', $record))
            ->assertRedirect(route('academic.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('student_academic_records', [
            'id' => $record->id,
            'course_name' => 'Statistika Bisnis',
        ]);
    }
}
