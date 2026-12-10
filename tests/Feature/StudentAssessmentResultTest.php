<?php

namespace Tests\Feature;

use App\Models\AssessmentDraft;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class StudentAssessmentResultTest extends ApiTestCase
{
    private const API = '/api/student/assessment/result';

    public function test_authenticated_student_without_submission_sees_empty_state_even_with_a_saved_draft(): void
    {
        $student = $this->user();
        $this->actingAs($student, 'web');

        $this->get('/assessment/result')
            ->assertOk()
            ->assertSee('Belum Mengajukan')
            ->assertSee('Anda belum mengajukan Career Assessment.')
            ->assertDontSee('Feedback Assessor');
        $this->getJson(self::API)->assertOk()->assertExactJson(['data' => ['submission' => null]]);

        $student->assessmentDrafts()->create();

        $this->get('/assessment/result')->assertOk()->assertSee('Belum Mengajukan');
        $this->getJson(self::API)->assertOk()->assertExactJson(['data' => ['submission' => null]]);
    }

    public function test_under_review_returns_only_the_students_submission_status(): void
    {
        $submission = $this->submissionFor($this->user());
        $evaluation = $submission->evaluations()->create([
            'assessor_id' => $submission->assessor_id,
            'score' => 91,
            'evaluation_notes' => 'Evaluasi internal yang masih ditinjau',
            'feedback' => 'Feedback internal yang belum terbit',
            'career_recommendation' => 'Rekomendasi internal yang belum terbit',
        ]);

        $this->authenticate()->get(self::API)
            ->assertOk()
            ->assertExactJson(['data' => ['submission' => [
                'id' => $submission->id,
                'status' => AssessmentDraft::STATUS_UNDER_REVIEW,
                'version' => $submission->version,
                'submitted_at' => $submission->submitted_at->toISOString(),
            ]]]);

        $this->actingAs($this->user(), 'web');
        $this->get('/assessment/result')
            ->assertOk()
            ->assertSee('Sedang Ditinjau')
            ->assertSee('Perbarui Status')
            ->assertDontSee($evaluation->evaluation_notes)
            ->assertDontSee($evaluation->feedback)
            ->assertDontSee($evaluation->career_recommendation);
        $this->getJson('/assessment/result')
            ->assertOk()
            ->assertJsonPath('submission.status', AssessmentDraft::STATUS_UNDER_REVIEW)
            ->assertJsonMissingPath('evaluation');
    }

    public function test_revision_shows_the_shared_note_and_existing_revision_links(): void
    {
        $submission = $this->submissionFor($this->user());
        $submission->evaluations()->create([
            'assessor_id' => $submission->assessor_id,
            'evaluation_notes' => 'Evaluasi internal sebelum revisi',
        ]);
        $note = 'Lengkapi KHS semester 3 dan periksa jawaban assessment.';

        $this->actingAs($this->user('assessor'), 'web')
            ->post(route('assessor.submissions.revision.store', $submission), ['revision_notes' => $note])
            ->assertRedirect(route('assessor.submissions.show', $submission));

        $this->actingAs($this->user(), 'web');
        $this->get('/assessment/result')
            ->assertOk()
            ->assertSee('Perlu Revisi')
            ->assertSee($note)
            ->assertSee('href="'.route('assessment.fill').'"', false)
            ->assertSee('href="'.route('academic.index').'"', false)
            ->assertDontSee('Evaluasi internal sebelum revisi');
        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.submission.status', AssessmentDraft::STATUS_REVISION_REQUIRED)
            ->assertJsonPath('data.submission.revision_notes', $note)
            ->assertJsonMissingPath('data.evaluation');
    }

    public function test_published_status_never_exposes_an_unpublished_current_evaluation_or_an_older_version(): void
    {
        $submission = $this->submissionFor($this->user());
        $submission->update([
            'status' => AssessmentDraft::STATUS_PUBLISHED,
            'version' => 2,
            'published_at' => now(),
        ]);
        $submission->evaluations()->create([
            'submission_version' => 1,
            'assessor_id' => $submission->assessor_id,
            'published_at' => now(),
            'evaluation_notes' => 'Evaluasi versi lama',
        ]);
        $submission->evaluations()->create([
            'submission_version' => 2,
            'assessor_id' => $submission->assessor_id,
            'evaluation_notes' => 'Evaluasi versi aktif belum terbit',
        ]);

        $this->actingAs($this->user(), 'web');
        $this->get('/assessment/result')
            ->assertOk()
            ->assertSee('Hasil belum dapat dimuat')
            ->assertSee('Coba Lagi')
            ->assertDontSee('Evaluasi versi lama')
            ->assertDontSee('Evaluasi versi aktif belum terbit');
        $this->getJson(route('assessment.drafts.result', $submission))
            ->assertOk()
            ->assertJsonMissingPath('evaluation');
        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.submission.status', AssessmentDraft::STATUS_PUBLISHED)
            ->assertJsonMissingPath('data.evaluation');
    }

    public function test_result_cannot_be_selected_using_another_students_identifiers(): void
    {
        $student = $this->user();
        $otherStudent = User::factory()->create(['role_id' => $student->role_id]);
        $ownSubmission = $this->submissionFor($student);
        $otherSubmission = $this->submissionFor($otherStudent);
        $otherSubmission->update([
            'status' => AssessmentDraft::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $otherSubmission->evaluations()->create([
            'assessor_id' => $otherSubmission->assessor_id,
            'published_at' => now(),
            'evaluation_notes' => 'Evaluasi khusus mahasiswa lain',
        ]);

        $this->actingAs($student, 'web');
        $this->get(route('assessment.drafts.result', $otherSubmission))->assertForbidden();

        $query = '?'.http_build_query(['user_id' => $otherStudent->id, 'draft' => $otherSubmission->id]);
        $this->get('/assessment/result'.$query)->assertOk()->assertDontSee('Evaluasi khusus mahasiswa lain');
        $this->getJson(self::API.$query)
            ->assertOk()
            ->assertJsonPath('data.submission.id', $ownSubmission->id)
            ->assertJsonMissingPath('data.evaluation');
    }

    public function test_guests_cannot_read_results(): void
    {
        $this->get('/assessment/result')->assertRedirect(route('login'));
        $this->getJson(self::API)->assertUnauthorized();
    }

    public static function staffRoles(): array
    {
        return [['admin'], ['assessor']];
    }

    #[DataProvider('staffRoles')]
    public function test_non_students_cannot_access_student_results(string $role): void
    {
        $this->authenticate($role)->getJson(self::API)->assertForbidden();
        $this->actingAs($this->user($role), 'web')->get('/assessment/result')->assertForbidden();
    }

    public function test_result_read_failure_shows_a_retry_and_returns_an_api_error(): void
    {
        $this->actingAs($this->user(), 'web');
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'from "assessment_drafts"')) {
                throw new QueryException($query->connectionName, $query->sql, $query->bindings, new RuntimeException('Result read failed.'));
            }
        });

        $this->get('/assessment/result')
            ->assertServiceUnavailable()
            ->assertSee('Hasil belum dapat dimuat')
            ->assertSee('Coba Lagi')
            ->assertDontSee('Result read failed.');
        $this->getJson(self::API)
            ->assertServiceUnavailable()
            ->assertExactJson(['message' => 'Status dan hasil analisis tidak dapat dimuat.']);
    }

    private function submissionFor(User $student): AssessmentDraft
    {
        return $student->assessmentDrafts()->create([
            'assessor_id' => $this->user('assessor')->id,
            'status' => AssessmentDraft::STATUS_UNDER_REVIEW,
            'submitted_at' => now()->startOfSecond(),
        ]);
    }
}
