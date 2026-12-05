<?php

namespace Tests\Feature;

use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\SubmissionAcademicSnapshot;
use App\Models\SubmissionAnswerSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StudentAssessmentSubmissionTest extends ApiTestCase
{
    private function createUserWithRole(string $roleName, string $email): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::factory()->create([
            'email' => $email,
            'role_id' => $role->id,
        ]);
    }

    private function activeQuestions()
    {
        return AssessmentQuestion::with('options')
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();
    }

    private function completeAllAssessmentAnswers(User $student, ?int $skipLastN = 0): AssessmentDraft
    {
        $draft = AssessmentDraft::firstOrCreate(
            ['user_id' => $student->id, 'status' => AssessmentDraft::STATUS_DRAFT],
            ['last_saved_at' => now()]
        );

        $questions = $this->activeQuestions();
        $limit = max(0, $questions->count() - $skipLastN);

        foreach ($questions->take($limit) as $index => $question) {
            $option = $question->options[$index % $question->options->count()];
            AssessmentAnswer::updateOrCreate(
                [
                    'assessment_draft_id' => $draft->id,
                    'assessment_question_id' => $question->id,
                ],
                [
                    'assessment_option_id' => $option->id,
                ]
            );
        }

        if ($limit > 0) {
            $draft->update([
                'last_question_id' => $questions[$limit - 1]->id,
                'last_saved_at' => now(),
            ]);
        }

        return $draft->fresh();
    }

    private function createValidAcademicRecord(User $student, array $overrides = []): StudentAcademicRecord
    {
        return StudentAcademicRecord::create(array_merge([
            'user_id' => $student->id,
            'semester' => 3,
            'academic_term' => '2025/2026 Ganjil',
            'course_code' => 'SI301',
            'course_name' => 'Analisis dan Perancangan Sistem Informasi',
            'sks' => 3,
            'grade' => 'A',
            'notes' => 'Memenuhi capaian pembelajaran mata kuliah.',
        ], $overrides));
    }

    public function test_scenario_1_rejects_submission_when_both_assessment_and_academic_are_incomplete(): void
    {
        $student = $this->user('mahasiswa');

        $hub = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $hub->assertOk()
            ->assertSee('Career Assessment Belum Lengkap')
            ->assertSee('Academic Profile &amp; KHS Belum Lengkap', false)
            ->assertSee('Pengajuan belum dapat dilakukan. Masih ada data yang perlu dilengkapi.')
            ->assertSee('Submit for Review');

        $this->assertMatchesRegularExpression('/disabled[^>]*>\s*<svg[^>]*>.*Submit for Review/s', $hub->getContent());

        // Direct backend submit must be rejected
        $this->postJson(route('assessment.submit'))
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.',
            ])
            ->assertJsonValidationErrors(['submission', 'assessment', 'academic']);

        $this->assertSame(0, AssessmentDraft::where('user_id', $student->id)->where('status', 'UNDER_REVIEW')->count());
    }

    public function test_scenario_2_displays_academic_deficiency_when_assessment_complete_but_khs_missing(): void
    {
        $student = $this->user('mahasiswa');
        $this->completeAllAssessmentAnswers($student);

        $hub = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $hub->assertOk()
            ->assertSee('Career Assessment Lengkap')
            ->assertSee('Academic Profile &amp; KHS Belum Lengkap', false)
            ->assertSee('Belum ada data mata kuliah dan nilai KHS yang dimasukkan.')
            ->assertSee('Isi Data Akademik &amp; KHS', false);

        $this->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error', 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.')
            ->assertSessionHasErrors(['academic']);

        $this->assertDatabaseMissing('assessment_drafts', [
            'user_id' => $student->id,
            'status' => AssessmentDraft::STATUS_UNDER_REVIEW,
        ]);
    }

    public function test_scenario_3_displays_assessment_deficiency_when_khs_complete_but_assessment_incomplete(): void
    {
        $student = $this->user('mahasiswa');
        $this->completeAllAssessmentAnswers($student, skipLastN: 2);
        $this->createValidAcademicRecord($student);

        $hub = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $hub->assertOk()
            ->assertSee('Career Assessment Belum Lengkap')
            ->assertSee('Academic Profile &amp; KHS Lengkap', false)
            ->assertSee('2 pertanyaan belum dijawab')
            ->assertSee('Lanjutkan Assessment');

        $this->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error', 'Pengajuan belum dapat dilakukan. Periksa kembali data yang belum lengkap.')
            ->assertSessionHasErrors(['assessment']);
    }

    public function test_scenario_4_5_and_8_single_valid_course_enables_submit_for_review_and_cancel_creates_no_submission(): void
    {
        $student = $this->user('mahasiswa');
        $this->completeAllAssessmentAnswers($student);
        // Scenario 5: Single valid course must be accepted as complete (no arbitrary minimum course/SKS rules).
        $this->createValidAcademicRecord($student, ['sks' => 2, 'grade' => 'B']);

        $hub = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $hub->assertOk()
            ->assertSee('Siap Diajukan')
            ->assertSee('Career Assessment Lengkap')
            ->assertSee('Academic Profile &amp; KHS Lengkap', false)
            ->assertSee('Submit for Review')
            ->assertSee('data-open-submit-modal', false)
            ->assertSee('Konfirmasi Pengajuan Career Assessment')
            ->assertSee('Lengkap (50 dari 50 jawaban valid)')
            ->assertSee('Lengkap (1 Semester, 1 Mata Kuliah, 2 SKS)')
            ->assertSee('Pastikan seluruh data Career Assessment dan Academic Profile &amp; KHS sudah benar. Setelah pengajuan dikirim, data yang ditinjau akan dikunci selama proses review oleh Assessor.', false)
            ->assertSee('Cancel')
            ->assertSee('Konfirmasi Pengajuan');

        // Scenario 8: Opening hub & cancelling modal does not call POST /assessment/submit -> status stays DRAFT
        $this->assertDatabaseHas('assessment_drafts', [
            'user_id' => $student->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
        ]);
        $this->assertDatabaseMissing('assessment_drafts', [
            'user_id' => $student->id,
            'status' => AssessmentDraft::STATUS_UNDER_REVIEW,
        ]);
    }

    public function test_scenario_6_rejects_submission_when_academic_data_is_invalid(): void
    {
        $student = $this->user('mahasiswa');
        $this->completeAllAssessmentAnswers($student);
        $this->createValidAcademicRecord($student, [
            'course_name' => 'Data Rusak',
            'semester' => 99,
            'grade' => 'Z',
            'sks' => 0,
        ]);

        $hub = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $hub->assertOk()
            ->assertSee('Perlu Perbaikan')
            ->assertSee('Academic Profile &amp; KHS Belum Lengkap', false);

        $this->postJson(route('assessment.submit'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic']);
    }

    public function test_scenario_7_rejects_submission_when_assessment_answer_references_foreign_option(): void
    {
        $student = $this->user('mahasiswa');
        $draft = $this->completeAllAssessmentAnswers($student);

        $questions = $this->activeQuestions();
        $q1 = $questions[0];
        $foreignOption = $questions[1]->options[0];

        // Corrupt the DB option link for Q1 to point to Q2's option
        AssessmentAnswer::where('assessment_draft_id', $draft->id)
            ->where('assessment_question_id', $q1->id)
            ->update(['assessment_option_id' => $foreignOption->id]);

        $this->actingAs($student, 'web')
            ->postJson(route('assessment.submit'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assessment']);
    }

    public function test_scenario_9_10_16_and_17_confirmed_submission_stores_snapshots_under_review_and_persists_across_refresh_and_relogin(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $draft = $this->completeAllAssessmentAnswers($student);
        $this->createValidAcademicRecord($student, ['course_code' => 'SI401', 'course_name' => 'Enterprise Architecture', 'sks' => 3, 'grade' => 'A']);

        $response = $this->actingAs($student, 'web')->post(route('assessment.submit'));

        $response->assertRedirect(route('assessment.index'))
            ->assertSessionHas(
                'status',
                'Pengajuan berhasil dikirim. Career Assessment dan data akademik Anda sekarang sedang menunggu peninjauan Assessor.'
            );

        $draft->refresh();
        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $draft->status);
        $this->assertNotNull($draft->submitted_at);
        $this->assertSame($assessor->id, $draft->assessor_id);

        // Snapshots stored accurately
        $this->assertSame(50, SubmissionAnswerSnapshot::where('assessment_draft_id', $draft->id)->where('version', 1)->count());
        $this->assertSame(1, SubmissionAcademicSnapshot::where('assessment_draft_id', $draft->id)->where('version', 1)->count());
        $this->assertDatabaseHas('submission_academic_snapshots', [
            'assessment_draft_id' => $draft->id,
            'course_code' => 'SI401',
            'course_name' => 'Enterprise Architecture',
            'grade' => 'A',
        ]);

        // Scenario 16: Refreshing /assessment shows UNDER_REVIEW & submission details
        $refreshed = $this->get(route('assessment.index'));
        $refreshed->assertOk()
            ->assertSee('UNDER_REVIEW')
            ->assertSee('Pengajuan telah dikirim dan sedang ditinjau oleh Assessor.')
            ->assertSee('Dikunci selama peninjauan')
            ->assertDontSee('data-open-submit-modal', false);

        // Scenario 17: Logout and login again keeps consistent UNDER_REVIEW state
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->postJson('/login', [
            'email' => $student->email,
            'password' => config('career_compass.demo_password'),
        ])->assertOk();

        $relogged = $this->get(route('assessment.index'));
        $relogged->assertOk()
            ->assertSee('UNDER_REVIEW')
            ->assertSee('Status: <strong>UNDER_REVIEW</strong>', false);
    }

    public function test_scenario_11_database_failure_rolls_back_transaction_and_shows_failure_notice(): void
    {
        $student = $this->user('mahasiswa');
        $draft = $this->completeAllAssessmentAnswers($student);
        $this->createValidAcademicRecord($student);

        // Simulate a database failure during snapshot creation inside the transaction
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'insert into "submission_academic_snapshots"')
                || str_contains($query->sql, 'insert into `submission_academic_snapshots`')) {
                throw new RuntimeException('Simulated DB write failure');
            }
        });

        $response = $this->actingAs($student, 'web')->post(route('assessment.submit'));
        $response->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error', 'Pengajuan gagal dikirim. Silakan coba kembali.');

        // Status must remain DRAFT and no partial snapshots left behind
        $this->assertSame(AssessmentDraft::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->submitted_at);
        $this->assertSame(0, SubmissionAnswerSnapshot::where('assessment_draft_id', $draft->id)->count());
        $this->assertSame(0, SubmissionAcademicSnapshot::where('assessment_draft_id', $draft->id)->count());
    }

    public function test_scenario_12_and_13_prevents_duplicate_submission_and_locks_assessment_and_academic_data_during_under_review(): void
    {
        $student = $this->user('mahasiswa');
        $draft = $this->completeAllAssessmentAnswers($student);
        $record = $this->createValidAcademicRecord($student);

        $this->actingAs($student, 'web')->post(route('assessment.submit'))->assertRedirect(route('assessment.index'));
        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $draft->fresh()->status);

        // Scenario 12: Repeated submit attempts do not create duplicate submissions
        $this->postJson(route('assessment.submit'))
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.',
            ]);
        $this->assertSame(1, AssessmentDraft::where('user_id', $student->id)->count());

        // Scenario 13: Locked assessment & academic endpoints reject modifications
        $this->post(route('assessment.start'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error', 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');

        $this->get(route('assessment.fill'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error', 'Data sedang ditinjau oleh Assessor sehingga tidak dapat diubah saat ini.');

        $q1 = $this->activeQuestions()->firstOrFail();
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $q1->id,
            'assessment_option_id' => $q1->options[0]->id,
        ])->assertForbidden();

        $this->postJson(route('assessment.drafts.save', $draft), [
            'assessment_question_id' => $q1->id,
            'assessment_option_id' => $q1->options[0]->id,
        ])->assertForbidden();

        // Academic profile mutations are also locked
        $this->post(route('academic.store'), [
            'semester' => 4,
            'course_name' => 'Mata Kuliah Baru',
            'sks' => 3,
            'grade' => 'A',
        ])->assertRedirect(route('academic.index'))->assertSessionHas('error');

        $this->put(route('academic.update', $record), [
            'semester' => 3,
            'course_name' => 'Diubah Saat Review',
            'sks' => 3,
            'grade' => 'C',
        ])->assertRedirect(route('academic.index'))->assertSessionHas('error');

        $this->delete(route('academic.destroy', $record))
            ->assertRedirect(route('academic.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('student_academic_records', [
            'id' => $record->id,
            'course_name' => 'Analisis dan Perancangan Sistem Informasi',
            'grade' => 'A',
        ]);
    }

    public function test_scenario_14_and_15_enforces_ownership_and_assessor_authorization_boundaries(): void
    {
        $studentA = $this->user('mahasiswa');
        $studentB = $this->createUserWithRole(Role::MAHASISWA, 'student.b.us05@careercompass.test');
        $assignedAssessor = $this->user('assessor');
        $otherAssessor = $this->createUserWithRole(Role::ASSESSOR, 'assessor2.us05@careercompass.test');

        $draftA = $this->completeAllAssessmentAnswers($studentA);
        $this->createValidAcademicRecord($studentA);

        $this->actingAs($studentA, 'web')->post(route('assessment.submit'))->assertRedirect(route('assessment.index'));
        $draftA->refresh();
        $this->assertSame($assignedAssessor->id, $draftA->assessor_id);

        // Scenario 14: Student B cannot access Student A's submission
        $this->actingAs($studentB, 'web')
            ->get(route('assessment.drafts.show', $draftA))
            ->assertForbidden();

        $this->actingAs($studentB, 'web')
            ->get(route('assessor.submissions.show', $draftA))
            ->assertForbidden();

        // Scenario 15: Unassigned Assessor cannot access submission; Assigned Assessor can view read-only snapshot
        $this->actingAs($otherAssessor, 'web')
            ->get(route('assessor.submissions.show', $draftA))
            ->assertForbidden();

        $this->actingAs($assignedAssessor, 'web')
            ->get(route('assessor.submissions.show', $draftA))
            ->assertOk()
            ->assertViewIs('assessor.submissions.show')
            ->assertSee($studentA->name)
            ->assertSee('UNDER_REVIEW')
            ->assertSee('Analisis dan Perancangan Sistem Informasi');

        // Unsubmitted DRAFT cannot be opened even by an Assessor
        $unsubmittedDraft = $this->completeAllAssessmentAnswers($studentB);
        $this->actingAs($assignedAssessor, 'web')
            ->get(route('assessor.submissions.show', $unsubmittedDraft))
            ->assertForbidden();
    }

    public function test_revision_required_submission_can_be_edited_and_resubmitted_with_incremented_snapshot_version(): void
    {
        $student = $this->user('mahasiswa');
        $draft = $this->completeAllAssessmentAnswers($student);
        $record = $this->createValidAcademicRecord($student);

        $this->actingAs($student, 'web')->post(route('assessment.submit'))->assertRedirect(route('assessment.index'));
        $draft->refresh();
        $this->assertSame(1, $draft->version);

        // Simulate future US-07 Assessor requesting revision
        $draft->update([
            'status' => AssessmentDraft::STATUS_REVISION_REQUIRED,
            'revision_notes' => 'Mohon lengkapi catatan mata kuliah semester 3.',
        ]);

        // Student sees REVISION_REQUIRED and can edit & resubmit
        $this->actingAs($student, 'web')
            ->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('REVISION_REQUIRED')
            ->assertSee('Mohon lengkapi catatan mata kuliah semester 3.')
            ->assertSee('Submit for Review');

        $record->update(['grade' => 'AB']);

        $this->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('status');

        $draft->refresh();
        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $draft->status);
        $this->assertSame(2, $draft->version);
        $this->assertDatabaseHas('submission_academic_snapshots', [
            'assessment_draft_id' => $draft->id,
            'version' => 2,
            'grade' => 'AB',
        ]);
    }
}
