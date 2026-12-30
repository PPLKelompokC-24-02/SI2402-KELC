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

class AssessorEvaluationWebTest extends ApiTestCase
{
    private function createUserWithRole(string $roleName, string $email, array $attributes = []): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return User::factory()->create(array_merge([
            'email' => $email,
            'role_id' => $role->id,
        ], $attributes));
    }

    private function prepareAndSubmitForStudent(User $student, ?User $assignedAssessor = null): AssessmentDraft
    {
        $draft = AssessmentDraft::create([
            'user_id' => $student->id,
            'assessor_id' => $assignedAssessor?->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
            'last_saved_at' => now(),
        ]);

        $questions = AssessmentQuestion::with('options')
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('id')
            ->get();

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
            'semester' => 4,
            'academic_term' => '2025/2026 Genap',
            'course_code' => 'SI305',
            'course_name' => 'Manajemen Basis Data',
            'sks' => 3,
            'grade' => 'A',
            'notes' => 'Menguasai SQL dan pemodelan relasional.',
        ]);

        $this->actingAs($student, 'web')
            ->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'));

        return $draft->fresh(['user', 'assessor', 'answerSnapshots', 'academicSnapshots']);
    }

    /**
     * US-06 AC-01: Assessor melihat daftar pengajuan yang ditugaskan kepadanya saja.
     */
    public function test_us06_ac01_assessor_list_shows_only_assigned_non_draft_submissions(): void
    {
        $assessor1 = $this->user('assessor');
        $assessor2 = $this->createUserWithRole(Role::ASSESSOR, 'assessor2@careercompass.test', ['name' => 'Assessor Dua']);

        $student1 = $this->user('mahasiswa');
        $student2 = $this->createUserWithRole(Role::MAHASISWA, 'mhs2@careercompass.test', ['name' => 'Mahasiswa Kedua', 'nim' => '1202230002']);
        $studentDraft = $this->createUserWithRole(Role::MAHASISWA, 'mhs3@careercompass.test', ['name' => 'Mahasiswa Belum Submit']);

        $submission1 = $this->prepareAndSubmitForStudent($student1, $assessor1);
        $this->prepareAndSubmitForStudent($student2, $assessor2);

        AssessmentDraft::create([
            'user_id' => $studentDraft->id,
            'assessor_id' => $assessor1->id,
            'status' => AssessmentDraft::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($assessor1, 'web')->get(route('assessor.submissions.index'));

        $response->assertOk()
            ->assertSee($student1->name)
            ->assertSee($student1->nim)
            ->assertSee(route('assessor.submissions.show', $submission1), false)
            ->assertDontSee('Mahasiswa Kedua')
            ->assertDontSee('Mahasiswa Belum Submit');

        // Route menu sidebar lainnya juga dapat dibuka oleh Assessor
        $this->actingAs($assessor1, 'web')->get(route('assessor.reviews.index'))->assertOk()->assertSee($student1->name);
        $this->actingAs($assessor1, 'web')->get(route('assessor.evaluations.index'))->assertOk()->assertSee($student1->name);
    }

    /**
     * US-06 AC-02 & AC-03: Detail pengajuan menampilkan snapshot (bukan data live) dan status Belum Dinilai.
     */
    public function test_us06_ac02_ac03_detail_shows_versioned_snapshots_and_belum_dinilai_status(): void
    {
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->prepareAndSubmitForStudent($student, $assessor);

        // Ubah record live di DB (simulasi perubahan data mentah) -> detail tetap harus baca snapshot
        StudentAcademicRecord::where('user_id', $student->id)->update(['course_name' => 'Nama Live Berubah']);

        $firstAnswerSnapshot = $submission->answerSnapshots->firstOrFail();

        $response = $this->actingAs($assessor, 'web')->get(route('assessor.submissions.show', $submission));

        $response->assertOk()
            ->assertSee($student->name)
            ->assertSee('UNDER_REVIEW')
            ->assertSee('Belum Dinilai')
            ->assertSee('Manajemen Basis Data')
            ->assertDontSee('Nama Live Berubah')
            ->assertSee($firstAnswerSnapshot->question_code)
            ->assertSee($firstAnswerSnapshot->question_statement)
            ->assertSee($firstAnswerSnapshot->option_label);

        // Daftar pengajuan juga menampilkan status Belum Dinilai pada baris pengajuan
        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index'))
            ->assertOk()
            ->assertSee('as-pill-ungraded', false);
    }

    /**
     * US-06 AC-04: Assessor dapat melihat nilai penilaian yang sebelumnya sudah tersimpan.
     */
    public function test_us06_ac04_assessor_can_see_previously_saved_score(): void
    {
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->prepareAndSubmitForStudent($student, $assessor);

        AssessmentEvaluation::create([
            'assessment_draft_id' => $submission->id,
            'submission_version' => $submission->version,
            'assessor_id' => $assessor->id,
            'score' => 86.5,
            'evaluation_notes' => 'Penguasaan konsep sistem dan basis data sangat baik.',
            'feedback' => 'Perkuat portofolio proyek analitik.',
            'career_recommendation' => 'Data Analyst',
            'evaluated_at' => now(),
        ]);

        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index'))
            ->assertOk()
            ->assertSee('Nilai: 86.5')
            ->assertDontSee('as-pill-ungraded', false);

        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.show', $submission))
            ->assertOk()
            ->assertSee('Sudah Dinilai')
            ->assertSee('86.5')
            ->assertSee('Penguasaan konsep sistem dan basis data sangat baik.');
    }

    /**
     * US-06 AC-05: Pembatasan akses berdasarkan role dan kepemilikan penugasan Assessor.
     */
    public function test_us06_ac05_access_is_restricted_by_role_and_assessor_assignment(): void
    {
        $assessor1 = $this->user('assessor');
        $assessor2 = $this->createUserWithRole(Role::ASSESSOR, 'assessor.other@careercompass.test');
        $student = $this->user('mahasiswa');
        $admin = $this->user('admin');

        $submission = $this->prepareAndSubmitForStudent($student, $assessor1);

        // Tamu diarahkan ke login (logout terlebih dahulu setelah submit sebagai mahasiswa)
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->get(route('assessor.submissions.index'))->assertRedirect(route('login'));
        $this->get(route('assessor.submissions.show', $submission))->assertRedirect(route('login'));

        // Mahasiswa dan Admin ditolak dari route Assessor
        foreach ([$student, $admin] as $unauthorized) {
            $this->actingAs($unauthorized, 'web')->get(route('assessor.submissions.index'))->assertForbidden();
            $this->actingAs($unauthorized, 'web')->get(route('assessor.reviews.index'))->assertForbidden();
            $this->actingAs($unauthorized, 'web')->get(route('assessor.evaluations.index'))->assertForbidden();
            $this->actingAs($unauthorized, 'web')->get(route('assessor.submissions.show', $submission))->assertForbidden();
            $this->actingAs($unauthorized, 'web')->put(route('assessor.submissions.evaluation.update', $submission), [
                'evaluation_notes' => 'Tidak sah',
                'feedback' => 'Tidak sah',
                'career_recommendation' => 'Tidak sah',
            ])->assertForbidden();
            $this->actingAs($unauthorized, 'web')->post(route('assessor.submissions.revision.store', $submission), [
                'revision_notes' => 'Tidak sah',
            ])->assertForbidden();
        }

        // Assessor lain tidak dapat membuka atau mengevaluasi pengajuan yang bukan tugasnya
        $this->actingAs($assessor2, 'web')->get(route('assessor.submissions.show', $submission))->assertForbidden();
        $this->actingAs($assessor2, 'web')->put(route('assessor.submissions.evaluation.update', $submission), [
            'score' => 90,
            'evaluation_notes' => 'Tidak berwenang',
            'feedback' => 'Tidak berwenang',
            'career_recommendation' => 'Tidak berwenang',
        ])->assertForbidden();
        $this->actingAs($assessor2, 'web')->post(route('assessor.submissions.revision.store', $submission), [
            'revision_notes' => 'Tidak berwenang',
        ])->assertForbidden();
    }

    /**
     * US-07 AC-01, AC-02, AC-03, AC-08:
     * Assessor menyimpan evaluasi, feedback, dan rekomendasi karier;
     * evaluasi yang belum dipublikasikan TIDAK ditampilkan ke mahasiswa, dan tampil setelah dipublikasikan.
     */
    public function test_us07_ac01_to_ac03_and_ac08_evaluation_saved_and_hidden_until_published(): void
    {
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->prepareAndSubmitForStudent($student, $assessor);

        $category = CareerCategory::where('name', 'Data & Analytics')->firstOrFail();
        $profession = Profession::where('career_category_id', $category->id)->firstOrFail();

        // Validasi menolak input kosong / tidak valid
        $this->actingAs($assessor, 'web')->from(route('assessor.submissions.show', $submission))
            ->put(route('assessor.submissions.evaluation.update', $submission), [
                'score' => 150,
                'evaluation_notes' => '  ',
                'feedback' => '',
            ])
            ->assertRedirect(route('assessor.submissions.show', $submission))
            ->assertSessionHasErrors(['score', 'evaluation_notes', 'feedback', 'career_recommendation']);

        // Simpan evaluasi valid
        $response = $this->actingAs($assessor, 'web')->put(route('assessor.submissions.evaluation.update', $submission), [
            'score' => 91,
            'evaluation_notes' => 'Konsistensi jawaban mengarah pada analitik data dan performa KHS sangat baik.',
            'feedback' => 'Perdalam proyek SQL dan visualisasi dashboard.',
            'recommended_career_category_id' => $category->id,
            'recommended_profession_id' => $profession->id,
            'career_recommendation' => 'Direkomendasikan fokus pada jalur Data Analyst.',
        ]);

        $response->assertRedirect(route('assessor.submissions.show', $submission))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('assessment_evaluations', [
            'assessment_draft_id' => $submission->id,
            'submission_version' => $submission->version,
            'assessor_id' => $assessor->id,
            'score' => 91,
            'evaluation_notes' => 'Konsistensi jawaban mengarah pada analitik data dan performa KHS sangat baik.',
            'feedback' => 'Perdalam proyek SQL dan visualisasi dashboard.',
            'recommended_career_category_id' => $category->id,
            'recommended_profession_id' => $profession->id,
            'career_recommendation' => 'Direkomendasikan fokus pada jalur Data Analyst.',
            'published_at' => null,
        ]);

        // AC-08: Mahasiswa tidak melihat hasil evaluasi yang belum dipublikasikan
        $studentView = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $studentView->assertOk()
            ->assertSee('UNDER_REVIEW')
            ->assertDontSee('Konsistensi jawaban mengarah pada analitik data')
            ->assertDontSee('Perdalam proyek SQL dan visualisasi dashboard.')
            ->assertDontSee('Direkomendasikan fokus pada jalur Data Analyst.')
            ->assertDontSee('Hasil Evaluasi &amp; Rekomendasi Karier (Published)', false);

        // Ketika dipublikasikan (status PUBLISHED + published_at terisi), mahasiswa berhak melihatnya
        $evaluation = $submission->fresh()->currentEvaluation();
        $evaluation->update(['published_at' => now()]);
        $submission->update([
            'status' => AssessmentDraft::STATUS_PUBLISHED,
            'published_at' => now(),
            'published_by' => $assessor->id,
        ]);

        $publishedView = $this->actingAs($student, 'web')->get(route('assessment.index'));
        $publishedView->assertOk()
            ->assertSee('PUBLISHED')
            ->assertSee('Hasil Evaluasi &amp; Rekomendasi Karier (Published)', false)
            ->assertSee('91')
            ->assertSee('Konsistensi jawaban mengarah pada analitik data')
            ->assertSee('Perdalam proyek SQL dan visualisasi dashboard.')
            ->assertSee('Direkomendasikan fokus pada jalur Data Analyst.');
    }

    /**
     * US-07 AC-04, AC-05, AC-06, AC-07:
     * Assessor meminta revisi -> status Revision Required -> mahasiswa melihat catatan revisi,
     * memperbaiki data, dan mengirim ulang dengan versi snapshot bertambah.
     */
    public function test_us07_ac04_to_ac07_revision_flow_end_to_end(): void
    {
        $assessor = $this->user('assessor');
        $student = $this->user('mahasiswa');
        $submission = $this->prepareAndSubmitForStudent($student, $assessor);

        // AC-04: Catatan revisi wajib diisi
        $this->actingAs($assessor, 'web')->from(route('assessor.submissions.show', $submission))
            ->post(route('assessor.submissions.revision.store', $submission), [
                'revision_notes' => '   ',
            ])
            ->assertRedirect(route('assessor.submissions.show', $submission))
            ->assertSessionHasErrors(['revision_notes']);

        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->fresh()->status);

        // AC-04 & AC-05: Permintaan revisi mengubah status menjadi REVISION_REQUIRED (Revision Required)
        $this->actingAs($assessor, 'web')
            ->post(route('assessor.submissions.revision.store', $submission), [
                'revision_notes' => 'Mohon perbarui nilai mata kuliah Manajemen Basis Data dan tambahkan mata kuliah semester 5.',
            ])
            ->assertRedirect(route('assessor.submissions.show', $submission));

        $submission->refresh();
        $this->assertSame(AssessmentDraft::STATUS_REVISION_REQUIRED, $submission->status);
        $this->assertSame(
            'Mohon perbarui nilai mata kuliah Manajemen Basis Data dan tambahkan mata kuliah semester 5.',
            $submission->revision_notes
        );

        // Assessor melihat badge Revision Required
        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.show', $submission))
            ->assertOk()
            ->assertSee('Revision Required');

        // AC-06: Mahasiswa melihat catatan revisi di halaman assessment, fill, dan academic-profile
        $this->actingAs($student, 'web')->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('Revision Required')
            ->assertSee('Mohon perbarui nilai mata kuliah Manajemen Basis Data dan tambahkan mata kuliah semester 5.');

        $this->actingAs($student, 'web')->get(route('assessment.fill'))
            ->assertOk()
            ->assertSee('Revision Required')
            ->assertSee('Mohon perbarui nilai mata kuliah Manajemen Basis Data dan tambahkan mata kuliah semester 5.');

        $this->actingAs($student, 'web')->get(route('academic.index'))
            ->assertOk()
            ->assertSee('Mohon perbarui nilai mata kuliah Manajemen Basis Data dan tambahkan mata kuliah semester 5.');

        // Mahasiswa memperbaiki jawaban Career Assessment saat status REVISION_REQUIRED
        $firstQuestion = AssessmentQuestion::with('options')->where('is_active', true)->orderBy('code')->orderBy('id')->firstOrFail();
        $newOption = $firstQuestion->options->last();
        $this->actingAs($student, 'web')->putJson(route('assessment.drafts.answers.upsert', $submission), [
            'assessment_question_id' => $firstQuestion->id,
            'assessment_option_id' => $newOption->id,
        ])->assertOk();

        // Mahasiswa memperbarui data mata kuliah lama dan menambah mata kuliah baru
        $existingRecord = StudentAcademicRecord::where('user_id', $student->id)->firstOrFail();
        $this->actingAs($student, 'web')->put(route('academic.update', $existingRecord), [
            'entry_mode' => 'manual',
            'semester' => 4,
            'academic_term' => '2025/2026 Genap',
            'course_code' => 'SI305',
            'course_name' => 'Manajemen Basis Data Terapan',
            'sks' => 3,
            'grade' => 'AB',
        ])->assertRedirect(route('academic.index'));

        $this->actingAs($student, 'web')->post(route('academic.store'), [
            'entry_mode' => 'manual',
            'semester' => 5,
            'academic_term' => '2026/2027 Ganjil',
            'course_code' => 'SI409',
            'course_name' => 'Business Intelligence',
            'sks' => 3,
            'grade' => 'AB',
        ])->assertRedirect(route('academic.index'));

        // AC-07: Mahasiswa mengirim ulang melalui mekanisme submit US-05
        $this->actingAs($student, 'web')->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'));

        $submission->refresh();
        $this->assertSame(AssessmentDraft::STATUS_UNDER_REVIEW, $submission->status);
        $this->assertSame(2, $submission->version);
        $this->assertSame($assessor->id, $submission->assessor_id);

        // Versi baru belum dinilai oleh Assessor dan memuat snapshot jawaban + KHS yang sudah diperbaiki
        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.show', $submission))
            ->assertOk()
            ->assertSee('VERSI 2')
            ->assertSee('Belum Dinilai')
            ->assertSee('Manajemen Basis Data Terapan')
            ->assertSee('Business Intelligence')
            ->assertSee($newOption->label);
    }

    /**
     * US-06 filter daftar & US-07 isolasi evaluasi per versi pengajuan serta AC-08 saat REVISION_REQUIRED.
     */
    public function test_us06_list_filters_and_us07_evaluation_version_isolation(): void
    {
        $assessor = $this->user('assessor');
        $student1 = $this->user('mahasiswa');
        $student2 = $this->createUserWithRole(Role::MAHASISWA, 'mhs.filter@careercompass.test', [
            'name' => 'Rani Filter',
            'nim' => '1202230099',
        ]);

        $sub1 = $this->prepareAndSubmitForStudent($student1, $assessor);
        $sub2 = $this->prepareAndSubmitForStudent($student2, $assessor);

        // Evaluasi versi 1 untuk student1 lalu minta revisi
        $this->actingAs($assessor, 'web')->put(route('assessor.submissions.evaluation.update', $sub1), [
            'score' => 75,
            'evaluation_notes' => 'Catatan versi 1 sebelum revisi.',
            'feedback' => 'Feedback versi 1.',
            'career_recommendation' => 'Rekomendasi versi 1.',
        ])->assertRedirect(route('assessor.submissions.show', $sub1));

        $this->actingAs($assessor, 'web')->post(route('assessor.submissions.revision.store', $sub1), [
            'revision_notes' => 'Lengkapi KHS semester terbaru.',
        ])->assertRedirect(route('assessor.submissions.show', $sub1));

        // AC-08: Evaluasi internal v1 tetap tidak tampil ke mahasiswa meskipun status REVISION_REQUIRED
        $this->actingAs($student1, 'web')->get(route('assessment.index'))
            ->assertOk()
            ->assertSee('Lengkapi KHS semester terbaru.')
            ->assertDontSee('Catatan versi 1 sebelum revisi.')
            ->assertDontSee('Feedback versi 1.')
            ->assertDontSee('Rekomendasi versi 1.');

        // Filter daftar Assessor berdasarkan status, grade, dan keyword pencarian
        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index', ['status' => 'REVISION_REQUIRED']))
            ->assertOk()
            ->assertSee($student1->name)
            ->assertDontSee('Rani Filter');

        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index', ['grade' => 'ungraded']))
            ->assertOk()
            ->assertSee('Rani Filter')
            ->assertDontSee($student1->name);

        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index', ['grade' => 'graded']))
            ->assertOk()
            ->assertSee($student1->name)
            ->assertDontSee('Rani Filter');

        $this->actingAs($assessor, 'web')->get(route('assessor.submissions.index', ['q' => '1202230099']))
            ->assertOk()
            ->assertSee('Rani Filter')
            ->assertDontSee($student1->name);

        // Student1 mengajukan ulang -> versi 2
        $this->actingAs($student1, 'web')->post(route('assessment.submit'))
            ->assertRedirect(route('assessment.index'));

        $sub1->refresh();
        $this->assertSame(2, $sub1->version);
        $this->assertSame('Belum Dinilai', $sub1->scoreStatusLabel());

        // Assessor menyimpan evaluasi baru untuk versi 2; evaluasi versi 1 tidak tertimpa
        $this->actingAs($assessor, 'web')->put(route('assessor.submissions.evaluation.update', $sub1), [
            'score' => 92,
            'evaluation_notes' => 'Catatan versi 2 setelah revisi.',
            'feedback' => 'Feedback versi 2.',
            'career_recommendation' => 'Rekomendasi versi 2.',
        ])->assertRedirect(route('assessor.submissions.show', $sub1));

        $this->assertDatabaseHas('assessment_evaluations', [
            'assessment_draft_id' => $sub1->id,
            'submission_version' => 1,
            'score' => 75,
            'evaluation_notes' => 'Catatan versi 1 sebelum revisi.',
        ]);

        $this->assertDatabaseHas('assessment_evaluations', [
            'assessment_draft_id' => $sub1->id,
            'submission_version' => 2,
            'score' => 92,
            'evaluation_notes' => 'Catatan versi 2 setelah revisi.',
        ]);
    }
}
