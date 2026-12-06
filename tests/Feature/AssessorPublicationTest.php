<?php

namespace Tests\Feature;

use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

class AssessorPublicationTest extends ApiTestCase
{
    private function createUserWithRole(string $roleName, string $email, array $overrides = []): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::factory()->create(array_merge([
            'email' => $email,
            'role_id' => $role->id,
        ], $overrides));
    }

    private function createUnderReviewSubmission(User $student, User $assessor, int $version = 1): AssessmentDraft
    {
        $questions = AssessmentQuestion::with('options')
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();

        $draft = AssessmentDraft::create([
            'user_id' => $student->id,
            'assessor_id' => $assessor->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
            'version' => $version,
            'last_saved_at' => now()->subHour(),
        ]);

        foreach ($questions as $index => $question) {
            $option = $question->options[$index % $question->options->count()];
            AssessmentAnswer::create([
                'assessment_draft_id' => $draft->id,
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $option->id,
            ]);
        }

        StudentAcademicRecord::create([
            'user_id' => $student->id,
            'semester' => 3,
            'academic_term' => '2025/2026 Ganjil',
            'course_code' => 'SI301',
            'course_name' => 'Analisis dan Perancangan Sistem Informasi',
            'sks' => 3,
            'grade' => 'A',
        ]);

        // Submit through real service so snapshots and UNDER_REVIEW state match US-05
        $this->actingAs($student, 'web')->post(route('assessment.submit'))->assertRedirect(route('assessment.index'));

        return $draft->fresh();
    }

    private function createCompleteEvaluation(AssessmentDraft $submission, User $assessor, array $overrides = []): AssessmentEvaluation
    {
        return AssessmentEvaluation::create(array_merge([
            'assessment_draft_id' => $submission->id,
            'version' => $submission->version,
            'assessor_id' => $assessor->id,
            'score' => 88.50,
            'evaluation_summary' => 'Mahasiswa menunjukkan ketertarikan kuat pada analisis sistem bisnis dan pemodelan proses.',
            'feedback' => 'Pertahankan nilai mata kuliah inti perancangan sistem dan tingkatkan portofolio studi kasus.',
            'recommendations' => 'System Analyst, Business Analyst',
        ], $overrides));
    }

    /**
     * AC-01: Assessor yang ditugaskan dapat membuka daftar dan detail pengajuan beserta evaluasi & snapshotnya.
     */
    public function test_ac01_assigned_assessor_can_open_publications_index_and_detail(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);
        $this->createCompleteEvaluation($submission, $assessor);

        // Menu sidebar Publikasi Hasil Analisis aktif di /home untuk Assessor
        $this->actingAs($assessor, 'web')
            ->get('/home')
            ->assertOk()
            ->assertSee('href="'.route('assessor.publications.index').'"', false);

        // Daftar publikasi
        $this->get(route('assessor.publications.index'))
            ->assertOk()
            ->assertViewIs('assessor.publications.index')
            ->assertSee($student->name)
            ->assertSee('Siap Dipublikasikan')
            ->assertSee('UNDER_REVIEW');

        // Detail publikasi
        $this->get(route('assessor.publications.show', $submission))
            ->assertOk()
            ->assertViewIs('assessor.publications.show')
            ->assertSee($student->name)
            ->assertSee('Analisis dan Perancangan Sistem Informasi')
            ->assertSee('ketertarikan kuat pada analisis sistem bisnis')
            ->assertSee('System Analyst, Business Analyst')
            ->assertSee('data-open-publish-modal', false);
    }

    /**
     * AC-01: Assessor yang tidak ditugaskan ditolak membuka maupun memublikasikan pengajuan.
     */
    public function test_ac01_unassigned_assessor_cannot_open_or_publish_submission(): void
    {
        $student = $this->user('mahasiswa');
        $assignedAssessor = $this->user('assessor');
        $otherAssessor = $this->createUserWithRole(Role::ASSESSOR, 'assessor.other@careercompass.test');

        $submission = $this->createUnderReviewSubmission($student, $assignedAssessor);
        $this->createCompleteEvaluation($submission, $assignedAssessor);

        // Tidak muncul pada index Assessor lain
        $this->actingAs($otherAssessor, 'web')
            ->get(route('assessor.publications.index'))
            ->assertOk()
            ->assertDontSee($student->name);

        // Ditolak pada show dan publish
        $this->get(route('assessor.publications.show', $submission))->assertForbidden();
        $this->post(route('assessor.publications.publish', $submission))->assertForbidden();
        $this->postJson(route('assessor.publications.publish', $submission))->assertForbidden();

        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->fresh()->status);
        $this->assertNull($submission->fresh()->published_at);
    }

    /**
     * AC-01: Pengajuan yang masih berstatus DRAFT tidak boleh dibuka oleh Assessor meskipun assessor_id terisi.
     */
    public function test_ac01_assessor_cannot_open_or_publish_unsubmitted_draft(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');

        $draft = AssessmentDraft::create([
            'user_id' => $student->id,
            'assessor_id' => $assessor->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
            'version' => 1,
        ]);

        $this->actingAs($assessor, 'web')
            ->get(route('assessor.publications.show', $draft))
            ->assertForbidden();

        $this->post(route('assessor.publications.publish', $draft))
            ->assertForbidden();
    }

    /**
     * AC-02: Evaluasi tidak lengkap (tidak ada record, kosong, atau hanya whitespace) menyebabkan publikasi ditolak.
     */
    public function test_ac02_incomplete_or_whitespace_evaluation_rejects_publication(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        // 1. Belum ada record evaluasi sama sekali
        $this->actingAs($assessor, 'web')
            ->get(route('assessor.publications.show', $submission))
            ->assertOk()
            ->assertSee('Evaluasi versi pengajuan aktif tersedia')
            ->assertDontSee('data-open-publish-modal', false);

        $this->postJson(route('assessor.publications.publish', $submission))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['publication', 'evaluation']);

        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->fresh()->status);

        // 2. Record evaluasi ada, namun evaluation_summary dan recommendations hanya whitespace
        $evaluation = AssessmentEvaluation::create([
            'assessment_draft_id' => $submission->id,
            'version' => $submission->version,
            'assessor_id' => $assessor->id,
            'evaluation_summary' => "   \n\t ",
            'recommendations' => '   ',
        ]);

        $this->postJson(route('assessor.publications.publish', $submission))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['evaluation_summary', 'recommendations']);

        // 3. evaluation_summary terisi, recommendations masih kosong
        $evaluation->update([
            'evaluation_summary' => 'Evaluasi lengkap.',
            'recommendations' => '',
        ]);

        $this->post(route('assessor.publications.publish', $submission))
            ->assertRedirect(route('assessor.publications.show', $submission))
            ->assertSessionHas('error')
            ->assertSessionHasErrors(['recommendations']);

        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->fresh()->status);
        $this->assertNull($submission->fresh()->published_at);
        $this->assertNull($submission->fresh()->published_by);
    }

    /**
     * AC-02: Field opsional (score dan feedback) tidak dipaksa wajib agar publikasi berhasil.
     */
    public function test_ac02_optional_fields_score_and_feedback_are_not_required_for_publication(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        $this->createCompleteEvaluation($submission, $assessor, [
            'score' => null,
            'feedback' => null,
        ]);

        $this->actingAs($assessor, 'web')
            ->post(route('assessor.publications.publish', $submission))
            ->assertRedirect(route('assessor.publications.show', $submission))
            ->assertSessionHas('status');

        $submission->refresh();
        $this->assertSame(AssessmentDraft::STATUS_PUBLISHED, $submission->status);
        $this->assertNotNull($submission->published_at);
        $this->assertSame($assessor->id, $submission->published_by);
    }

    /**
     * AC-02: Evaluasi versi lama (versi 1) tidak dapat dipakai untuk memublikasikan pengajuan versi terbaru (versi 2).
     */
    public function test_ac02_stale_evaluation_from_previous_version_cannot_be_published_for_new_version(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        // Evaluasi dibuat pada versi 1
        $this->createCompleteEvaluation($submission, $assessor, ['version' => 1]);

        // Simulasikan permintaan revisi dan resubmit oleh mahasiswa -> version menjadi 2
        $submission->update([
            'status' => AssessmentDraft::STATUS_REVISION_REQUIRED,
            'revision_notes' => 'Perbarui data KHS semester terbaru.',
        ]);

        $this->actingAs($student, 'web')
            ->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'));

        $submission->refresh();
        $this->assertSame(2, $submission->version);
        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->status);

        // Assessor membuka halaman publikasi: evaluasi versi 2 belum ada
        $this->actingAs($assessor, 'web')
            ->get(route('assessor.publications.show', $submission))
            ->assertOk()
            ->assertSee('Belum ada data evaluasi untuk Versi 2.')
            ->assertDontSee('data-open-publish-modal', false);

        // Publikasi ditolak karena evaluasi versi 1 tidak berlaku untuk versi 2
        $this->postJson(route('assessor.publications.publish', $submission))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['evaluation']);

        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->fresh()->status);

        // Setelah evaluasi versi 2 dibuat, barulah publikasi berhasil
        $this->createCompleteEvaluation($submission, $assessor, [
            'version' => 2,
            'evaluation_summary' => 'Evaluasi versi 2 sudah ditinjau ulang dan lengkap.',
            'recommendations' => 'Data Analyst, Business Intelligence Analyst',
        ]);

        $this->post(route('assessor.publications.publish', $submission))
            ->assertRedirect(route('assessor.publications.show', $submission))
            ->assertSessionHas('status');

        $this->assertSame(AssessmentDraft::STATUS_PUBLISHED, $submission->fresh()->status);
    }

    /**
     * AC-02: Pengajuan berstatus REVISION_REQUIRED tidak dapat dipublikasikan meskipun ada evaluasi.
     */
    public function test_ac02_revision_required_submission_cannot_be_published(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);
        $this->createCompleteEvaluation($submission, $assessor);

        $submission->update(['status' => AssessmentDraft::STATUS_REVISION_REQUIRED]);

        $this->actingAs($assessor, 'web')
            ->postJson(route('assessor.publications.publish', $submission))
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Publikasi hanya dapat dilakukan untuk pengajuan yang berstatus UNDER_REVIEW.',
            ]);

        $this->assertSame(AssessmentDraft::STATUS_REVISION_REQUIRED, $submission->fresh()->status);
    }

    /**
     * AC-03, AC-04, AC-06: Publikasi berhasil mengubah status ke PUBLISHED, mencatat published_at & published_by,
     * dan menolak publikasi ulang tanpa mengubah metadata publikasi awal.
     */
    public function test_ac03_ac04_ac06_publish_changes_status_records_audit_fields_and_blocks_republish(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);
        $this->createCompleteEvaluation($submission, $assessor);

        Carbon::setTestNow(Carbon::create(2026, 12, 6, 14, 30, 0, 'Asia/Jakarta'));

        try {
            $response = $this->actingAs($assessor, 'web')
                ->post(route('assessor.publications.publish', $submission));

            $response->assertRedirect(route('assessor.publications.show', $submission))
                ->assertSessionHas('status');

            $submission->refresh();
            $this->assertSame(AssessmentDraft::STATUS_PUBLISHED, $submission->status);
            $this->assertNotNull($submission->published_at);
            $this->assertSame($assessor->id, $submission->published_by);
            $firstPublishedAt = $submission->published_at->toIso8601String();

            // Detail assessor menampilkan status PUBLISHED dan metadata publikasi
            $this->get(route('assessor.publications.show', $submission))
                ->assertOk()
                ->assertSee('PUBLISHED')
                ->assertSee('Hasil Analisis Telah Dipublikasikan')
                ->assertSee($assessor->name)
                ->assertDontSee('data-open-publish-modal', false);

            // Upaya publikasi ulang ditolak (409) pada waktu yang berbeda dan tidak menimpa published_at
            Carbon::setTestNow(Carbon::create(2026, 12, 6, 16, 0, 0, 'Asia/Jakarta'));

            $this->postJson(route('assessor.publications.publish', $submission))
                ->assertStatus(409)
                ->assertJson([
                    'success' => false,
                    'message' => 'Hasil analisis ini sudah dipublikasikan dan tidak dapat dipublikasikan ulang.',
                ]);

            $this->assertSame($firstPublishedAt, $submission->fresh()->published_at->toIso8601String());
            $this->assertSame($assessor->id, $submission->fresh()->published_by);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * AC-05 & AC-06: Mahasiswa pemilik hanya dapat melihat hasil analisis setelah status PUBLISHED,
     * dan tidak melihat draft evaluasi sebelum dipublikasikan.
     */
    public function test_ac05_student_can_only_access_own_result_after_published_and_never_sees_draft_before(): void
    {
        $student = $this->user('mahasiswa');
        $otherStudent = $this->createUserWithRole(Role::MAHASISWA, 'student.other.us08@careercompass.test');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        $draftEvaluationText = 'Draft evaluasi rahasia belum boleh dilihat mahasiswa sebelum publish.';
        $draftRecommendationText = 'Rekomendasi Rahasia Pra-Publikasi';
        $this->createCompleteEvaluation($submission, $assessor, [
            'evaluation_summary' => $draftEvaluationText,
            'recommendations' => $draftRecommendationText,
        ]);

        // 1. Saat masih UNDER_REVIEW: mahasiswa pemilik tidak boleh mengakses hasil maupun melihat draft evaluasi
        $this->actingAs($student, 'web')
            ->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('UNDER_REVIEW')
            ->assertDontSee($draftEvaluationText)
            ->assertDontSee($draftRecommendationText)
            ->assertDontSee('Lihat Hasil Analisis');

        $this->get(route('assessment.result'))->assertForbidden();
        $this->get(route('assessment.drafts.result', $submission))->assertForbidden();

        // 2. Setelah dipublikasikan oleh Assessor
        $this->actingAs($assessor, 'web')
            ->post(route('assessor.publications.publish', $submission))
            ->assertRedirect(route('assessor.publications.show', $submission));

        // 3. Mahasiswa pemilik kini dapat melihat link di /assessment dan membuka hasil lengkap di /assessment/result
        $this->actingAs($student, 'web')
            ->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('PUBLISHED')
            ->assertSee('Lihat Hasil Analisis')
            ->assertSee($assessor->name);

        $this->get(route('assessment.result'))
            ->assertOk()
            ->assertViewIs('assessment.result')
            ->assertSee($draftEvaluationText)
            ->assertSee($draftRecommendationText)
            ->assertSee('Pertahankan nilai mata kuliah inti perancangan sistem')
            ->assertSee('88.50')
            ->assertSee($assessor->name)
            ->assertSee('bukan penentu mutlak');

        $this->get(route('assessment.drafts.result', $submission))
            ->assertOk()
            ->assertSee($draftEvaluationText);

        // 4. Mahasiswa lain ditolak mengakses hasil milik mahasiswa pertama
        $this->actingAs($otherStudent, 'web')
            ->get(route('assessment.drafts.result', $submission))
            ->assertForbidden();

        $this->get(route('assessment.result'))->assertForbidden();
    }

    /**
     * Keamanan & Otorisasi: Guest, Mahasiswa, dan Admin ditolak mengakses route publikasi Assessor,
     * dan Assessor/Admin ditolak mengakses route hasil khusus mahasiswa.
     */
    public function test_authorization_blocks_guests_and_unauthorized_roles(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $admin = $this->user('admin');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        $this->post(route('logout'));
        $this->app['auth']->forgetGuards();

        // Guest diarahkan ke halaman login
        $this->get(route('assessor.publications.index'))->assertRedirect(route('login'));
        $this->get(route('assessor.publications.show', $submission))->assertRedirect(route('login'));
        $this->post(route('assessor.publications.publish', $submission))->assertRedirect(route('login'));
        $this->get(route('assessment.result'))->assertRedirect(route('login'));
        $this->get(route('assessment.drafts.result', $submission))->assertRedirect(route('login'));

        // Mahasiswa & Admin dilarang membuka route Assessor
        foreach ([$student, $admin] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser, 'web')
                ->get(route('assessor.publications.index'))
                ->assertForbidden();
            $this->actingAs($unauthorizedUser, 'web')
                ->get(route('assessor.publications.show', $submission))
                ->assertForbidden();
            $this->actingAs($unauthorizedUser, 'web')
                ->post(route('assessor.publications.publish', $submission))
                ->assertForbidden();
        }

        // Assessor & Admin dilarang membuka route hasil khusus mahasiswa
        foreach ([$assessor, $admin] as $nonStudent) {
            $this->actingAs($nonStudent, 'web')
                ->get(route('assessment.result'))
                ->assertForbidden();
            $this->actingAs($nonStudent, 'web')
                ->get(route('assessment.drafts.result', $submission))
                ->assertForbidden();
        }
    }

    /**
     * Integritas DB: Satu versi pengajuan hanya dapat memiliki satu evaluasi (unique constraint draft + version).
     */
    public function test_database_enforces_unique_evaluation_per_submission_and_version(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $submission = $this->createUnderReviewSubmission($student, $assessor);

        $this->createCompleteEvaluation($submission, $assessor);

        $this->expectException(QueryException::class);

        $this->createCompleteEvaluation($submission, $assessor);
    }
}
