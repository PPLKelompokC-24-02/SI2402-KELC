<?php

namespace Tests\Feature;

use App\Models\AssessmentAnswer;
use App\Models\AssessmentDraft;
use App\Models\AssessmentEvaluation;
use App\Models\AssessmentQuestion;
use App\Models\CareerCategory;
use App\Models\Profession;
use App\Models\Role;
use App\Models\StudentAcademicRecord;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class AdminAssessmentResultTest extends ApiTestCase
{
    private const API_LIST = '/api/admin/assessment/results';

    private const WEB_LIST = '/admin/assessment/results';

    private function createStudent(string $name, string $email): User
    {
        $role = Role::where('name', Role::MAHASISWA)->firstOrFail();

        $student = new User([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make(config('career_compass.demo_password')),
        ]);
        $student->role()->associate($role);
        $student->save();

        return $student;
    }

    private function createSubmittedAssessment(
        User $student,
        User $assessor,
        string $status = AssessmentDraft::STATUS_UNDER_REVIEW,
        ?Carbon $publishedAt = null,
    ): AssessmentDraft {
        $questions = AssessmentQuestion::with('options')
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->take(3)
            ->get();

        $draft = AssessmentDraft::create([
            'user_id' => $student->id,
            'assessor_id' => $assessor->id,
            'status' => $status,
            'version' => 1,
            'last_saved_at' => now()->subHours(2),
            'submitted_at' => $status === AssessmentDraft::STATUS_DRAFT ? null : now()->subHour(),
            'published_at' => $publishedAt,
            'published_by' => $publishedAt ? $assessor->id : null,
        ]);

        if ($status !== AssessmentDraft::STATUS_DRAFT) {
            foreach ($questions as $index => $question) {
                $option = $question->options[$index % $question->options->count()];
                AssessmentAnswer::create([
                    'assessment_draft_id' => $draft->id,
                    'assessment_question_id' => $question->id,
                    'assessment_option_id' => $option->id,
                ]);

                $draft->answerSnapshots()->create([
                    'version' => 1,
                    'assessment_question_id' => $question->id,
                    'assessment_option_id' => $option->id,
                    'question_code' => $question->code,
                    'category_name' => $question->category?->name ?? 'Teknologi & Pengembangan Sistem',
                    'question_statement' => $question->statement,
                    'option_label' => $option->label,
                    'option_value' => $option->value,
                ]);
            }

            $record = StudentAcademicRecord::create([
                'user_id' => $student->id,
                'semester' => 3,
                'academic_term' => '2025/2026 Ganjil',
                'course_code' => 'SI301',
                'course_name' => 'Analisis dan Perancangan Sistem Informasi',
                'sks' => 3,
                'grade' => 'A',
            ]);

            $draft->academicSnapshots()->create([
                'version' => 1,
                'student_academic_record_id' => $record->id,
                'semester' => 3,
                'academic_term' => '2025/2026 Ganjil',
                'course_code' => 'SI301',
                'course_name' => 'Analisis dan Perancangan Sistem Informasi',
                'sks' => 3,
                'grade' => 'A',
            ]);
        }

        return $draft;
    }

    private function createPublishedResult(
        User $student,
        User $assessor,
        array $evaluationOverrides = [],
        ?Carbon $publishedAt = null,
    ): AssessmentDraft {
        $publishedTime = $publishedAt ?? now();
        $submission = $this->createSubmittedAssessment(
            $student,
            $assessor,
            AssessmentDraft::STATUS_PUBLISHED,
            $publishedTime,
        );

        $category = CareerCategory::first();
        $profession = $category
            ? Profession::where('career_category_id', $category->id)->first()
            : Profession::first();

        AssessmentEvaluation::create(array_merge([
            'assessment_draft_id' => $submission->id,
            'submission_version' => 1,
            'assessor_id' => $assessor->id,
            'score' => 89.5,
            'evaluation_notes' => 'Mahasiswa menunjukkan ketajaman analisis bisnis dan pemodelan proses.',
            'feedback' => 'Perkuat portofolio studi kasus sistem informasi enterprise.',
            'recommended_career_category_id' => $category?->id,
            'recommended_profession_id' => $profession?->id,
            'career_recommendation' => 'Cocok diarahkan ke peran System Analyst atau Business Analyst.',
            'evaluated_at' => $publishedTime->copy()->subMinutes(15),
            'published_at' => $publishedTime,
        ], $evaluationOverrides));

        return $submission;
    }

    public function test_01_admin_can_view_published_evaluation_list_on_web_and_api(): void
    {
        $admin = $this->user('admin');
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $publishedAt = Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta');

        $submission = $this->createPublishedResult($student, $assessor, [], $publishedAt);

        // Sidebar Monitoring Assessment aktif dan mengarah ke /admin/assessment/results
        $this->actingAs($admin, 'web')
            ->get('/home')
            ->assertOk()
            ->assertSee('href="'.url(self::WEB_LIST).'"', false)
            ->assertSee('Monitoring Assessment');

        $this->get(self::WEB_LIST)
            ->assertOk()
            ->assertViewIs('admin.assessment.results.index')
            ->assertSee('Monitoring Hasil Career Assessment')
            ->assertSee('Pantau hasil evaluasi Career Assessment mahasiswa yang telah dipublikasikan oleh Assessor.')
            ->assertSee('aria-current="page"', false)
            ->assertSee('data-results-url="'.self::API_LIST.'"', false)
            ->assertDontSee('Ubah Nilai')
            ->assertDontSee('Publikasikan Ulang');

        // Stateful session API (dipakai oleh frontend) & Bearer token API
        $this->assertContains(
            EnsureFrontendRequestsAreStateful::class,
            app('router')->getRoutes()->getByName('api.admin.assessment.results.index')->gatherMiddleware()
        );

        $this->withHeader('Referer', url(self::WEB_LIST))
            ->getJson(self::API_LIST)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $submission->id)
            ->assertJsonPath('data.0.status', AssessmentDraft::STATUS_PUBLISHED)
            ->assertJsonPath('data.0.student.name', $student->name)
            ->assertJsonPath('data.0.student.email', $student->email)
            ->assertJsonPath('data.0.assessor.name', $assessor->name)
            ->assertJsonMissingPath('data.0.student.nim');

        $this->authenticate('admin')
            ->getJson(self::API_LIST)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $submission->id);
    }

    public function test_02_to_06_admin_can_open_detail_and_see_score_notes_feedback_and_recommendation(): void
    {
        $admin = $this->user('admin');
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $category = CareerCategory::where('name', 'Data & Analytics')->first() ?? CareerCategory::firstOrFail();
        $profession = Profession::where('career_category_id', $category->id)->firstOrFail();

        $submission = $this->createPublishedResult($student, $assessor, [
            'score' => 93.25,
            'evaluation_notes' => 'Kemampuan analisis kebutuhan sistem sangat terstruktur.',
            'feedback' => 'Lanjutkan eksplorasi studi kasus SQL dan Business Intelligence.',
            'recommended_career_category_id' => $category->id,
            'recommended_profession_id' => $profession->id,
            'career_recommendation' => 'Fokuskan karier pada analisis data bisnis dan perancangan dashboard.',
        ]);

        // Web detail page renders read-only sections and active sidebar state
        $this->actingAs($admin, 'web')
            ->get(self::WEB_LIST.'/'.$submission->id)
            ->assertOk()
            ->assertViewIs('admin.assessment.results.show')
            ->assertSee('Detail Hasil Career Assessment')
            ->assertSee('Informasi Mahasiswa')
            ->assertSee('Hasil Career Assessment')
            ->assertSee('Catatan Evaluasi')
            ->assertSee('Feedback Assessor')
            ->assertSee('Rekomendasi Karier')
            ->assertSee('Informasi Assessor')
            ->assertSee('Kembali ke Monitoring Assessment')
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('assessor/submissions', false)
            ->assertDontSee('Simpan Evaluasi')
            ->assertDontSee('Ubah Nilai')
            ->assertDontSee('name="nim"', false);

        // API detail endpoint returns all required fields
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'/'.$submission->id)
            ->assertOk()
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.status', AssessmentDraft::STATUS_PUBLISHED)
            ->assertJsonPath('data.student.name', $student->name)
            ->assertJsonPath('data.student.email', $student->email)
            ->assertJsonMissingPath('data.student.nim')
            ->assertJsonPath('data.assessment.score', 93.25)
            ->assertJsonPath('data.assessment.formatted_score', '93.25')
            ->assertJsonPath('data.evaluation.evaluation_notes', 'Kemampuan analisis kebutuhan sistem sangat terstruktur.')
            ->assertJsonPath('data.evaluation.feedback', 'Lanjutkan eksplorasi studi kasus SQL dan Business Intelligence.')
            ->assertJsonPath('data.evaluation.recommended_category.name', $category->name)
            ->assertJsonPath('data.evaluation.recommended_profession.name', $profession->name)
            ->assertJsonPath('data.evaluation.career_recommendation', 'Fokuskan karier pada analisis data bisnis dan perancangan dashboard.')
            ->assertJsonPath('data.assessor.name', $assessor->name);
    }

    public function test_07_to_10_unpublished_under_review_revision_and_draft_evaluations_are_hidden_and_return_404(): void
    {
        $admin = $this->user('admin');
        $assessor = $this->user('assessor');

        $draftStudent = $this->createStudent('Draft Student', 'draft.student@careercompass.test');
        $reviewStudent = $this->createStudent('Review Student', 'review.student@careercompass.test');
        $revisionStudent = $this->createStudent('Revision Student', 'revision.student@careercompass.test');
        $staleStudent = $this->createStudent('Stale Published Student', 'stale.student@careercompass.test');
        $publishedStudent = $this->user('mahasiswa');

        $draft = $this->createSubmittedAssessment($draftStudent, $assessor, AssessmentDraft::STATUS_DRAFT);

        $underReview = $this->createSubmittedAssessment($reviewStudent, $assessor, AssessmentDraft::STATUS_UNDER_REVIEW);
        $underReview->evaluations()->create([
            'submission_version' => 1,
            'assessor_id' => $assessor->id,
            'score' => 77,
            'evaluation_notes' => 'Catatan internal UNDER_REVIEW tidak boleh bocor ke Admin.',
            'feedback' => 'Feedback internal belum terbit.',
            'career_recommendation' => 'Rekomendasi internal belum terbit.',
        ]);

        $revisionRequired = $this->createSubmittedAssessment($revisionStudent, $assessor, AssessmentDraft::STATUS_REVISION_REQUIRED);
        $revisionRequired->evaluations()->create([
            'submission_version' => 1,
            'assessor_id' => $assessor->id,
            'evaluation_notes' => 'Catatan internal REVISION_REQUIRED.',
            'revision_notes' => 'Lengkapi KHS semester 4.',
        ]);

        // Edge case: submission status PUBLISHED v2, tapi evaluasi v2 belum punya published_at (hanya v1 yang terbit)
        $staleSubmission = $this->createSubmittedAssessment($staleStudent, $assessor, AssessmentDraft::STATUS_PUBLISHED, now());
        $staleSubmission->update(['version' => 2]);
        $staleSubmission->evaluations()->create([
            'submission_version' => 1,
            'assessor_id' => $assessor->id,
            'evaluation_notes' => 'Evaluasi versi lama.',
            'published_at' => now()->subDay(),
        ]);
        $staleSubmission->evaluations()->create([
            'submission_version' => 2,
            'assessor_id' => $assessor->id,
            'evaluation_notes' => 'Evaluasi versi 2 belum dipublikasikan.',
            'published_at' => null,
        ]);

        $published = $this->createPublishedResult($publishedStudent, $assessor);

        // Daftar API hanya menampilkan 1 record Published yang valid
        $this->authenticate('admin')
            ->getJson(self::API_LIST)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertDontSee('Draft Student')
            ->assertDontSee('Review Student')
            ->assertDontSee('Revision Student')
            ->assertDontSee('Stale Published Student');

        // Akses detail non-published harus 404 (baik API maupun Web)
        foreach ([$draft, $underReview, $revisionRequired, $staleSubmission] as $nonPublished) {
            $this->authenticate('admin')
                ->getJson(self::API_LIST.'/'.$nonPublished->id)
                ->assertNotFound();

            $this->actingAs($admin, 'web')
                ->get(self::WEB_LIST.'/'.$nonPublished->id)
                ->assertNotFound();
        }
    }

    public function test_11_and_12_admin_cannot_modify_score_feedback_or_recommendation(): void
    {
        $admin = $this->user('admin');
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->createPublishedResult($student, $assessor, [
            'score' => 85,
            'evaluation_notes' => 'Catatan asli Assessor.',
            'feedback' => 'Feedback asli Assessor.',
            'career_recommendation' => 'Rekomendasi asli Assessor.',
        ]);

        // Endpoint monitoring Admin hanya mendukung GET (POST/PUT/PATCH/DELETE ditolak)
        foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
            $this->authenticate('admin')
                ->{$method}(self::API_LIST.'/'.$submission->id, [
                    'score' => 100,
                    'evaluation_notes' => 'Diubah Admin',
                    'feedback' => 'Diubah Admin',
                    'career_recommendation' => 'Diubah Admin',
                ])
                ->assertStatus(405);
        }

        // Admin juga tidak boleh mengakses endpoint update/publish milik Assessor
        $this->actingAs($admin, 'web')
            ->put(route('assessor.submissions.evaluation.update', $submission), [
                'score' => 100,
                'evaluation_notes' => 'Diubah Admin',
                'feedback' => 'Diubah Admin',
                'career_recommendation' => 'Diubah Admin',
            ])
            ->assertForbidden();

        $this->actingAs($admin, 'web')
            ->post(route('assessor.publications.publish', $submission))
            ->assertForbidden();

        // Data evaluasi asli tetap utuh
        $evaluation = $submission->publishedEvaluation();
        $this->assertNotNull($evaluation);
        $this->assertSame(85.0, $evaluation->score);
        $this->assertSame('Catatan asli Assessor.', $evaluation->evaluation_notes);
        $this->assertSame('Feedback asli Assessor.', $evaluation->feedback);
        $this->assertSame('Rekomendasi asli Assessor.', $evaluation->career_recommendation);
    }

    public function test_13_to_15_only_admin_can_access_monitoring_endpoints_and_pages(): void
    {
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->createPublishedResult($student, $assessor);

        // 15. Guest tanpa login
        $this->getJson(self::API_LIST)->assertUnauthorized();
        $this->getJson(self::API_LIST.'/'.$submission->id)->assertUnauthorized();
        $this->get(self::WEB_LIST)->assertRedirect(route('login'));
        $this->get(self::WEB_LIST.'/'.$submission->id)->assertRedirect(route('login'));

        // 13 & 14. Mahasiswa dan Assessor ditolak (403 Forbidden)
        foreach (['mahasiswa', 'assessor'] as $role) {
            $this->authenticate($role)->getJson(self::API_LIST)->assertForbidden();
            $this->authenticate($role)->getJson(self::API_LIST.'/'.$submission->id)->assertForbidden();

            $this->actingAs($this->user($role), 'web')->get(self::WEB_LIST)->assertForbidden();
            $this->actingAs($this->user($role), 'web')->get(self::WEB_LIST.'/'.$submission->id)->assertForbidden();
        }
    }

    public function test_16_search_by_student_name_and_email_works_correctly(): void
    {
        $assessor = $this->user('assessor');
        $s1 = $this->createStudent('Alya Putri Pratama', 'alya.putri@careercompass.test');
        $s2 = $this->createStudent('Bagas Ramadhan', 'bagas.unik@telkom.test');

        $r1 = $this->createPublishedResult($s1, $assessor);
        $r2 = $this->createPublishedResult($s2, $assessor);

        // Cari berdasarkan nama
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'?keyword=Alya')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $r1->id);

        // Cari berdasarkan email
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'?keyword=bagas.unik@telkom.test')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $r2->id);

        // Pencarian tidak ditemukan mengembalikan data kosong (tanpa error)
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'?keyword=TidakAdaSamaSekali')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_17_pagination_and_sorting_by_published_date_work(): void
    {
        $assessor = $this->user('assessor');

        $first = $this->createPublishedResult(
            $this->createStudent('Mahasiswa Pertama', 'mhs1@careercompass.test'),
            $assessor,
            [],
            Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta')
        );
        $second = $this->createPublishedResult(
            $this->createStudent('Mahasiswa Kedua', 'mhs2@careercompass.test'),
            $assessor,
            [],
            Carbon::create(2026, 12, 5, 9, 0, 0, 'Asia/Jakarta')
        );
        $third = $this->createPublishedResult(
            $this->createStudent('Mahasiswa Ketiga', 'mhs3@careercompass.test'),
            $assessor,
            [],
            Carbon::create(2026, 12, 9, 9, 0, 0, 'Asia/Jakarta')
        );

        // Default: newest first, per_page = 2
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'?per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.id', $third->id)
            ->assertJsonPath('data.1.id', $second->id);

        $this->getJson(self::API_LIST.'?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id);

        // Sort oldest first
        $this->getJson(self::API_LIST.'?sort=oldest&per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_18_and_19_published_data_via_us07_us08_matches_admin_monitoring_and_preserves_us09(): void
    {
        $student = $this->user('mahasiswa');
        $assessor = $this->user('assessor');
        $category = CareerCategory::where('name', 'Data & Analytics')->first() ?? CareerCategory::firstOrFail();
        $profession = Profession::where('career_category_id', $category->id)->firstOrFail();

        // Buat submission UNDER_REVIEW beserta snapshot sesuai US-05
        $submission = $this->createSubmittedAssessment($student, $assessor, AssessmentDraft::STATUS_UNDER_REVIEW);

        // 1. Assessor simpan evaluasi melalui endpoint US-07
        $this->actingAs($assessor, 'web')
            ->put(route('assessor.submissions.evaluation.update', $submission), [
                'score' => 91.5,
                'evaluation_notes' => 'Penguasaan konsep analitik data dan basis data sangat baik.',
                'feedback' => 'Perbanyak proyek eksplorasi data end-to-end.',
                'recommended_career_category_id' => $category->id,
                'recommended_profession_id' => $profession->id,
                'career_recommendation' => 'Sangat direkomendasikan meniti karier sebagai Data Analyst.',
            ])
            ->assertRedirect(route('assessor.submissions.show', $submission));

        // Sebelum publish: Admin tidak melihat hasil ini
        $this->authenticate('admin')
            ->getJson(self::API_LIST)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // 2. Assessor memublikasikan melalui endpoint US-08
        $this->actingAs($assessor, 'web')
            ->post(route('assessor.publications.publish', $submission))
            ->assertRedirect(route('assessor.publications.show', $submission));

        // 3. Admin melihat data yang sama persis di US-10
        $this->authenticate('admin')
            ->getJson(self::API_LIST.'/'.$submission->id)
            ->assertOk()
            ->assertJsonPath('data.student.email', $student->email)
            ->assertJsonPath('data.assessment.score', 91.5)
            ->assertJsonPath('data.evaluation.evaluation_notes', 'Penguasaan konsep analitik data dan basis data sangat baik.')
            ->assertJsonPath('data.evaluation.feedback', 'Perbanyak proyek eksplorasi data end-to-end.')
            ->assertJsonPath('data.evaluation.recommended_category.name', $category->name)
            ->assertJsonPath('data.evaluation.recommended_profession.name', $profession->name)
            ->assertJsonPath('data.evaluation.career_recommendation', 'Sangat direkomendasikan meniti karier sebagai Data Analyst.')
            ->assertJsonPath('data.assessor.name', $assessor->name);

        // 4. US-09 (mahasiswa melihat hasilnya sendiri) tetap berjalan normal tanpa regresi
        $this->actingAs($student, 'web')
            ->get(route('assessment.result'))
            ->assertOk()
            ->assertSee('Penguasaan konsep analitik data dan basis data sangat baik.')
            ->assertSee('Perbanyak proyek eksplorasi data end-to-end.')
            ->assertSee($profession->name)
            ->assertSee('91.5');

        $this->authenticate('mahasiswa')
            ->getJson(route('api.student.assessment.result'))
            ->assertOk()
            ->assertJsonPath('data.submission.status', AssessmentDraft::STATUS_PUBLISHED)
            ->assertJsonPath('data.evaluation.score', 91.5);
    }
}
