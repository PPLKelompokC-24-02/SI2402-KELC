<?php

namespace Tests\Feature;

use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentQuestion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;

class StudentCareerAssessmentTest extends ApiTestCase
{
    private function createStudent(string $email = 'mahasiswa2@careercompass.test'): User
    {
        $role = Role::where('name', Role::MAHASISWA)->firstOrFail();

        return User::factory()->create([
            'email' => $email,
            'role_id' => $role->id,
        ]);
    }

    private function orderedActiveQuestions()
    {
        return AssessmentQuestion::with(['category', 'options'])
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();
    }

    public function test_student_can_open_career_assessment_overview_and_see_us01_question_count(): void
    {
        $student = $this->user('mahasiswa');

        $this->actingAs($student, 'web')
            ->get('/home')
            ->assertOk()
            ->assertSee('href="'.route('assessment.index').'"', false);

        $response = $this->actingAs($student, 'web')
            ->get(route('assessment.index'));

        $response->assertOk()
            ->assertViewIs('assessment.index')
            ->assertSee('Career Assessment')
            ->assertSee('50 Pertanyaan')
            ->assertSee('3 Kategori')
            ->assertSee('0 dari 50 terjawab')
            ->assertSee('Start Assessment');
    }

    #[DataProvider('nonStudentRoles')]
    public function test_non_student_and_guest_cannot_access_student_assessment_routes(?string $role): void
    {
        $student = $this->user('mahasiswa');
        $draft = AssessmentDraft::create(['user_id' => $student->id, 'status' => AssessmentDraft::STATUS_DRAFT]);

        if ($role !== null) {
            $this->actingAs($this->user($role), 'web');
        }

        $getRoutes = [
            route('assessment.index'),
            route('assessment.fill'),
            route('assessment.drafts.show', $draft),
        ];

        foreach ($getRoutes as $url) {
            $response = $this->get($url);
            $role === null ? $response->assertRedirect(route('login')) : $response->assertForbidden();
        }

        $postStart = $this->post(route('assessment.start'));
        $role === null ? $postStart->assertRedirect(route('login')) : $postStart->assertForbidden();

        $putAnswer = $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => 1,
            'assessment_option_id' => 1,
        ]);
        $role === null ? $putAnswer->assertUnauthorized() : $putAnswer->assertForbidden();
    }

    public static function nonStudentRoles(): array
    {
        return [[null], ['admin'], ['assessor']];
    }

    public function test_starting_assessment_creates_single_draft_and_displays_us01_question(): void
    {
        $student = $this->user('mahasiswa');
        $firstQuestion = $this->orderedActiveQuestions()->firstOrFail();

        $this->actingAs($student, 'web')
            ->post(route('assessment.start'))
            ->assertRedirect(route('assessment.fill'));

        $this->assertSame(1, AssessmentDraft::where('user_id', $student->id)->count());
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();
        $this->assertSame(AssessmentDraft::STATUS_DRAFT, $draft->status);

        // Re-opening /assessment/start or /assessment/fill must NOT create a second draft.
        $this->post(route('assessment.start'))->assertRedirect(route('assessment.fill'));
        $fillResponse = $this->get(route('assessment.fill'));

        $this->assertSame(1, AssessmentDraft::where('user_id', $student->id)->count());

        $fillResponse->assertOk()
            ->assertViewIs('assessment.fill')
            ->assertSee('Question 1 of 50')
            ->assertSee('0 of 50 answered (0%)')
            ->assertSee($firstQuestion->code)
            ->assertSee($firstQuestion->statement)
            ->assertSee($firstQuestion->category->name)
            ->assertSee('Previous')
            ->assertSee('Save Draft')
            ->assertSee('Next');

        foreach ($firstQuestion->options as $option) {
            $fillResponse->assertSee($option->label);
        }
    }

    public function test_student_can_select_save_and_update_answer_without_duplication(): void
    {
        $student = $this->user('mahasiswa');
        $questions = $this->orderedActiveQuestions();
        $question1 = $questions[0];
        $option1 = $question1->options[1]; // value 2
        $option2 = $question1->options[4]; // value 5

        $this->actingAs($student, 'web')->post(route('assessment.start'));
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();

        // Save initial choice via JSON/AJAX
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $option1->id,
        ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Draft tersimpan',
                'status' => AssessmentDraft::STATUS_DRAFT,
                'answered_count' => 1,
                'total_questions' => 50,
                'progress_percent' => 2,
                'answer' => [
                    'assessment_question_id' => $question1->id,
                    'assessment_option_id' => $option1->id,
                ],
            ]);

        $this->assertDatabaseHas('assessment_answers', [
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $option1->id,
        ]);
        $this->assertSame(1, AssessmentAnswer::where('assessment_draft_id', $draft->id)->count());

        // Update answer for the same question -> must update existing row, no duplicate
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $option2->id,
        ])
            ->assertOk()
            ->assertJsonPath('answered_count', 1)
            ->assertJsonPath('answer.assessment_option_id', $option2->id);

        $this->assertSame(1, AssessmentAnswer::where('assessment_draft_id', $draft->id)->count());
        $this->assertDatabaseHas('assessment_answers', [
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $option2->id,
        ]);
        $this->assertDatabaseMissing('assessment_answers', [
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $option1->id,
        ]);

        // Status must remain DRAFT
        $this->assertSame(AssessmentDraft::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_database_unique_constraint_prevents_duplicate_answers_for_same_question_in_draft(): void
    {
        $student = $this->user('mahasiswa');
        $draft = AssessmentDraft::create(['user_id' => $student->id, 'status' => AssessmentDraft::STATUS_DRAFT]);
        $question = $this->orderedActiveQuestions()->firstOrFail();

        AssessmentAnswer::create([
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $question->options[0]->id,
        ]);

        $this->expectException(QueryException::class);

        AssessmentAnswer::create([
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $question->options[1]->id,
        ]);
    }

    public function test_navigation_previous_and_next_preserve_answers_and_allow_skipping(): void
    {
        $student = $this->user('mahasiswa');
        $questions = $this->orderedActiveQuestions();
        $question1 = $questions[0];
        $question2 = $questions[1];
        $question3 = $questions[2];

        $this->actingAs($student, 'web')->post(route('assessment.start'));
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();

        // Save answer on Q1 and navigate Next via form POST
        $this->post(route('assessment.drafts.save', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $question1->options[3]->id,
            'question' => 1,
            'intent' => 'next',
        ])->assertRedirect(route('assessment.fill', ['question' => 2]));

        // Q2 allows skipping (leaving unanswered) and moving Next to Q3
        $page2 = $this->get(route('assessment.fill', ['question' => 2]));
        $page2->assertOk()
            ->assertSee('Question 2 of 50')
            ->assertSee('1 of 50 answered (2%)')
            ->assertSee($question2->statement);

        $this->post(route('assessment.drafts.save', $draft), [
            'assessment_question_id' => $question2->id,
            'question' => 2,
            'intent' => 'next',
        ])->assertRedirect(route('assessment.fill', ['question' => 3]));

        $page3 = $this->get(route('assessment.fill', ['question' => 3]));
        $page3->assertOk()
            ->assertSee('Question 3 of 50')
            ->assertSee($question3->statement);

        // Navigate back to Q1 via Previous
        $this->post(route('assessment.drafts.save', $draft), [
            'question' => 2,
            'intent' => 'prev',
        ])->assertRedirect(route('assessment.fill', ['question' => 1]));

        $page1Again = $this->get(route('assessment.fill', ['question' => 1]));
        $page1Again->assertOk()
            ->assertSee('Question 1 of 50')
            ->assertSee('value="'.$question1->options[3]->id.'"', false);

        $this->assertMatchesRegularExpression(
            '/value="'.$question1->options[3]->id.'"[^>]*checked/s',
            $page1Again->getContent()
        );

        // Last question disables Next
        $lastPage = $this->get(route('assessment.fill', ['question' => 50]));
        $lastPage->assertOk()->assertSee('Question 50 of 50');
        $this->assertMatchesRegularExpression('/data-next-btn[^>]*disabled/s', $lastPage->getContent());
    }

    public function test_draft_and_answers_persist_across_page_refresh_and_logout_login(): void
    {
        $student = $this->user('mahasiswa');
        $questions = $this->orderedActiveQuestions();
        $question1 = $questions[0];
        $question2 = $questions[1];

        $this->actingAs($student, 'web')->post(route('assessment.start'));
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();

        // Answer Q1 and Q2
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $question1->options[2]->id,
        ])->assertOk();

        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question2->id,
            'assessment_option_id' => $question2->options[4]->id,
        ])->assertOk();

        // Simulate page refresh
        $refreshed = $this->get(route('assessment.fill'));
        $refreshed->assertOk()
            ->assertSee('Question 2 of 50')
            ->assertSee('2 of 50 answered (4%)')
            ->assertSee('Draft tersimpan')
            ->assertSee('Terakhir disimpan:');
        $this->assertMatchesRegularExpression(
            '/value="'.$question2->options[4]->id.'"[^>]*checked/s',
            $refreshed->getContent()
        );

        // Logout completely
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->assertGuest('web');

        // Login again
        $this->postJson('/login', [
            'email' => $student->email,
            'password' => config('career_compass.demo_password'),
        ])->assertOk();

        // Overview shows Lanjutkan Assessment, Draft status, and preserved progress
        $this->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('Lanjutkan Assessment')
            ->assertSee('2 dari 50 terjawab')
            ->assertSee('Draft');

        // Continuing resumes the same draft and displays previously saved answers
        $resumed = $this->get(route('assessment.fill'));
        $resumed->assertOk()
            ->assertSee('2 of 50 answered (4%)')
            ->assertSee('Question 2 of 50');

        $this->assertMatchesRegularExpression(
            '/value="'.$question2->options[4]->id.'"[^>]*checked/s',
            $resumed->getContent()
        );

        // Can still modify the previously saved answer on Q1
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $question1->options[0]->id,
        ])->assertOk();

        $this->assertDatabaseHas('assessment_answers', [
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $question1->options[0]->id,
        ]);
        $this->assertSame(1, AssessmentDraft::where('user_id', $student->id)->count());
    }

    public function test_student_cannot_access_or_modify_another_students_draft(): void
    {
        $studentA = $this->user('mahasiswa');
        $studentB = $this->createStudent('other.student@careercompass.test');

        $draftB = AssessmentDraft::create([
            'user_id' => $studentB->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
        ]);

        $question = $this->orderedActiveQuestions()->firstOrFail();
        $option = $question->options[2];

        AssessmentAnswer::create([
            'assessment_draft_id' => $draftB->id,
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $option->id,
        ]);

        // Student A attempts to view Student B's draft
        $this->actingAs($studentA, 'web')
            ->get(route('assessment.drafts.show', $draftB))
            ->assertForbidden();

        $this->actingAs($studentA, 'web')
            ->getJson(route('assessment.drafts.show', $draftB))
            ->assertForbidden();

        // Student A attempts to overwrite Student B's answer via PUT
        $this->actingAs($studentA, 'web')
            ->putJson(route('assessment.drafts.answers.upsert', $draftB), [
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $question->options[0]->id,
            ])
            ->assertForbidden();

        // Student A attempts to save Student B's draft via POST
        $this->actingAs($studentA, 'web')
            ->post(route('assessment.drafts.save', $draftB), [
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $question->options[0]->id,
            ])
            ->assertForbidden();

        // Verify Student B's answer was untouched
        $this->assertDatabaseHas('assessment_answers', [
            'assessment_draft_id' => $draftB->id,
            'assessment_question_id' => $question->id,
            'assessment_option_id' => $option->id,
        ]);
    }

    public function test_backend_validates_option_belongs_to_question_and_question_is_active(): void
    {
        $student = $this->user('mahasiswa');
        $questions = $this->orderedActiveQuestions();
        $question1 = $questions[0];
        $question2 = $questions[1];
        $foreignOption = $question2->options[0];

        $this->actingAs($student, 'web')->post(route('assessment.start'));
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();

        // Option from Q2 submitted for Q1 -> must fail validation (422)
        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question1->id,
            'assessment_option_id' => $foreignOption->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assessment_option_id']);

        $this->assertDatabaseMissing('assessment_answers', [
            'assessment_draft_id' => $draft->id,
            'assessment_question_id' => $question1->id,
        ]);

        // Deactivated question cannot be answered
        $question2->update(['is_active' => false]);

        $this->putJson(route('assessment.drafts.answers.upsert', $draft), [
            'assessment_question_id' => $question2->id,
            'assessment_option_id' => $foreignOption->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assessment_question_id']);

        // Deactivated question must not appear in the active assessment list
        $fillResponse = $this->get(route('assessment.fill'));
        $fillResponse->assertOk()
            ->assertSee('49 Pertanyaan')
            ->assertDontSee($question2->statement);
    }

    public function test_non_draft_assessment_cannot_be_modified(): void
    {
        $student = $this->user('mahasiswa');
        $lockedDraft = AssessmentDraft::create([
            'user_id' => $student->id,
            'status' => 'UNDER_REVIEW',
        ]);

        $question = $this->orderedActiveQuestions()->firstOrFail();

        $this->actingAs($student, 'web')
            ->putJson(route('assessment.drafts.answers.upsert', $lockedDraft), [
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $question->options[0]->id,
            ])
            ->assertForbidden();

        $this->actingAs($student, 'web')
            ->post(route('assessment.drafts.save', $lockedDraft), [
                'assessment_question_id' => $question->id,
                'assessment_option_id' => $question->options[0]->id,
            ])
            ->assertForbidden();
    }

    public function test_empty_question_bank_is_handled_gracefully(): void
    {
        $student = $this->user('mahasiswa');
        AssessmentQuestion::query()->update(['is_active' => false]);

        $this->actingAs($student, 'web')
            ->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('Bank soal asesmen belum tersedia')
            ->assertDontSee('Start Assessment');

        $this->actingAs($student, 'web')
            ->post(route('assessment.start'))
            ->assertRedirect(route('assessment.index'))
            ->assertSessionHas('error');

        $this->actingAs($student, 'web')
            ->get(route('assessment.fill'))
            ->assertOk()
            ->assertSee('Belum ada pertanyaan asesmen aktif');

        $this->assertSame(0, AssessmentDraft::where('user_id', $student->id)->count());
    }

    public function test_manual_save_draft_returns_toast_feedback_and_updates_last_saved_timestamp(): void
    {
        $student = $this->user('mahasiswa');
        $questions = $this->orderedActiveQuestions();
        $question1 = $questions[0];
        $question2 = $questions[1];

        $this->actingAs($student, 'web')->post(route('assessment.start'));
        $draft = AssessmentDraft::where('user_id', $student->id)->firstOrFail();

        // Before first save: status shows Belum disimpan & Belum ada penyimpanan
        $this->get(route('assessment.fill'))
            ->assertOk()
            ->assertSee('Belum disimpan')
            ->assertSee('Belum ada penyimpanan');

        // Manual Save Draft via AJAX returns exact Indonesian feedback & formatted timestamp
        $jsonSave = $this->postJson(route('assessment.drafts.save', $draft), [
            'question' => 1,
            'intent' => 'save',
            'answers' => [
                [
                    'assessment_question_id' => $question1->id,
                    'assessment_option_id' => $question1->options[2]->id,
                ],
                [
                    'assessment_question_id' => $question2->id,
                    'assessment_option_id' => $question2->options[3]->id,
                ],
            ],
        ]);

        $jsonSave->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.',
                'status' => AssessmentDraft::STATUS_DRAFT,
                'answered_count' => 2,
                'total_questions' => 50,
                'progress_percent' => 4,
            ]);

        $this->assertNotEmpty($jsonSave->json('last_saved_at'));
        $this->assertStringContainsString('WIB', (string) $jsonSave->json('last_saved_label'));
        $this->assertSame(2, AssessmentAnswer::where('assessment_draft_id', $draft->id)->count());

        // Manual Save Draft via standard HTML form redirects with toast flash status
        $formSave = $this->post(route('assessment.drafts.save', $draft), [
            'question' => 2,
            'intent' => 'save',
            'assessment_question_id' => $question2->id,
            'assessment_option_id' => $question2->options[4]->id,
        ]);

        $formSave->assertRedirect(route('assessment.fill', ['question' => 2]))
            ->assertSessionHas('status', 'Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.');

        // Toast notification renders cleanly inside #sa-toast-container without duplicating answers
        $this->followingRedirects()
            ->post(route('assessment.drafts.save', $draft), [
                'question' => 2,
                'intent' => 'save',
            ])
            ->assertOk()
            ->assertSee('Draft berhasil disimpan. Kamu bisa melanjutkan asesmen kapan saja.')
            ->assertSee('Draft tersimpan')
            ->assertSee('Terakhir disimpan:');

        $this->assertSame(2, AssessmentAnswer::where('assessment_draft_id', $draft->id)->count());
        $this->assertSame(1, AssessmentDraft::where('user_id', $student->id)->count());
        $this->assertSame(AssessmentDraft::STATUS_DRAFT, $draft->fresh()->status);
    }
}
