<?php

namespace Tests\Feature;

use App\Models\AssessmentCategory;
use App\Models\AssessmentQuestion;
use Database\Seeders\AssessmentQuestionBankSeeder;
use PHPUnit\Framework\Attributes\DataProvider;

class AssessmentQuestionApiTest extends ApiTestCase
{
    private const QUESTIONS = '/api/admin/assessment/questions';

    private const CATEGORIES = '/api/admin/assessment/categories';

    public function test_admin_can_create_and_view_a_question(): void
    {
        $payload = $this->payload();
        unset($payload['is_active']);

        $created = $this->authenticate('admin')->postJson(self::QUESTIONS, $payload)
            ->assertCreated()
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.statement', $payload['statement'])
            ->assertJsonPath('data.category.code', 'K01')
            ->assertJsonPath('data.options.0.value', 1)
            ->assertJsonPath('data.options.4.label', 'Sangat Setuju')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.seed_key');

        $id = $created->json('data.id');

        $this->getJson(self::QUESTIONS.'/'.$id)
            ->assertOk()
            ->assertJsonPath('data', $created->json('data'));
        $this->assertDatabaseHas('assessment_questions', ['id' => $id, 'assessment_category_id' => $payload['assessment_category_id']]);
        $this->assertSame(5, AssessmentQuestion::findOrFail($id)->options()->count());
    }

    public function test_admin_can_replace_question_fields_and_labels_while_preserving_option_ids(): void
    {
        $question = $this->question()->load('options');
        $options = $this->payload()['options'];
        $options[1]['label'] = 'Agak Tidak Setuju';
        $payload = $this->payload([
            'code' => $question->code,
            'statement' => 'Pernyataan assessment yang diperbarui.',
            'assessment_category_id' => $this->category('K02')->id,
            'options' => array_reverse($options),
        ]);

        $this->authenticate('admin')->putJson(self::QUESTIONS.'/'.$question->id, $payload)
            ->assertOk()
            ->assertJsonPath('data.statement', $payload['statement'])
            ->assertJsonPath('data.category.code', 'K02')
            ->assertJsonPath('data.options.1.label', 'Agak Tidak Setuju')
            ->assertJsonPath('data.options.1.id', $question->options[1]->id);

        $actualOptions = $question->options()->get();
        $this->assertSame($question->options->modelKeys(), $actualOptions->modelKeys());
        $this->assertSame('Agak Tidak Setuju', $actualOptions[1]->label);
        $this->assertSame($payload['assessment_category_id'], $question->fresh()->assessment_category_id);
    }

    public function test_admin_can_patch_a_statement_without_replacing_remaining_fields(): void
    {
        $question = $this->question()->load('options');

        $this->authenticate('admin')->patchJson(self::QUESTIONS.'/'.$question->id, ['statement' => 'Pernyataan yang direvisi.'])
            ->assertOk()
            ->assertJsonPath('data.statement', 'Pernyataan yang direvisi.')
            ->assertJsonPath('data.code', $question->code)
            ->assertJsonPath('data.category.id', $question->assessment_category_id)
            ->assertJsonPath('data.is_active', true);

        $this->assertSame($question->options->toArray(), $question->options()->get()->toArray());
    }

    public function test_delete_deactivates_the_question_and_patch_can_restore_it(): void
    {
        $question = $this->question()->load('options');
        $url = self::QUESTIONS.'/'.$question->id;

        $this->authenticate('admin')->deleteJson($url.'?force=true')->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson($url)->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('assessment_questions', ['id' => $question->id, 'is_active' => false]);
        $this->assertSame($question->options->toArray(), $question->options()->get()->toArray());
        $this->assertSame($question->assessment_category_id, $question->category()->firstOrFail()->id);

        $this->patchJson($url, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertTrue($question->fresh()->is_active);
        $this->patchJson($url, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_admin_can_list_categories_and_paginated_questions(): void
    {
        $this->authenticate('admin')->getJson(self::CATEGORIES)->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.code', 'K01')
            ->assertJsonPath('data.1.name', 'Data & Analitik')
            ->assertJsonPath('data.2.name', 'Bisnis, Produk & UX');

        $this->getJson(self::QUESTIONS.'?per_page=2&page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'CA-003')
            ->assertJsonPath('meta.total', 50)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonStructure(['links' => ['first', 'last', 'prev', 'next']]);
    }

    public function test_admin_can_filter_by_category_and_status(): void
    {
        $category = $this->category('K01');
        $this->question()->update(['is_active' => false]);
        $this->question('CA-018')->update(['is_active' => false]);
        $url = self::QUESTIONS.'?assessment_category_id='.$category->id;

        $this->authenticate('admin')->getJson($url.'&status=all')->assertOk()->assertJsonPath('meta.total', 17);
        $this->getJson($url.'&status=active')->assertOk()->assertJsonPath('meta.total', 16);
        $this->getJson($url.'&status=inactive')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'CA-001');
    }

    public function test_admin_can_search_by_code_and_statement(): void
    {
        $this->authenticate('admin')->getJson(self::QUESTIONS.'?keyword=ca-001')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'CA-001');
        $this->getJson(self::QUESTIONS.'?keyword='.urlencode('dashboard indikator kinerja'))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'CA-029');
        $this->getJson(self::QUESTIONS.'?keyword=ca-001&assessment_category_id='.$this->category('K02')->id)->assertOk()
            ->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
        $this->getJson(self::QUESTIONS.'?keyword=frasa-tidak-ditemukan')->assertOk()
            ->assertJsonPath('data', [])->assertJsonPath('message', 'Tidak ada soal assessment yang ditemukan.');
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_question_payload_returns_validation_errors(string $field, mixed $value, string $error): void
    {
        $payload = $this->payload();
        data_set($payload, $field, $value);

        $this->authenticate('admin')->postJson(self::QUESTIONS, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($error);
        $this->assertDatabaseCount('assessment_questions', 50);
        $this->assertDatabaseCount('assessment_options', 250);
    }

    public static function invalidPayloads(): array
    {
        return [
            'missing code' => ['code', null, 'code'],
            'duplicate code' => ['code', 'CA-001', 'code'],
            'missing statement' => ['statement', null, 'statement'],
            'blank statement' => ['statement', '   ', 'statement'],
            'missing category' => ['assessment_category_id', null, 'assessment_category_id'],
            'unknown category' => ['assessment_category_id', 99999, 'assessment_category_id'],
            'too few options' => ['options', array_fill(0, 4, ['value' => 1, 'label' => 'Tidak Setuju']), 'options'],
            'too many options' => ['options.5', ['value' => 5, 'label' => 'Sangat Setuju'], 'options'],
            'duplicate value' => ['options.0.value', 2, 'options.0.value'],
            'out-of-range value' => ['options.4.value', 6, 'options.4.value'],
            'fractional value' => ['options.0.value', 1.5, 'options.0.value'],
            'boolean value' => ['options.0.value', true, 'options.0.value'],
            'blank label' => ['options.0.label', '   ', 'options.0.label'],
            'non-Likert option field' => ['options.0.is_correct', true, 'options.0'],
            'invalid status' => ['is_active', 'active', 'is_active'],
        ];
    }

    public function test_put_requires_a_full_payload_and_invalid_patch_preserves_the_question(): void
    {
        $question = $this->question()->load('options');
        $url = self::QUESTIONS.'/'.$question->id;

        $this->authenticate('admin')->putJson($url, ['statement' => 'Tidak lengkap.'])->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'assessment_category_id', 'options', 'is_active']);
        $this->patchJson($url, ['code' => 'CA-002'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->patchJson($url, ['statement' => 'Perubahan tidak valid.', 'options' => [$this->payload()['options'][0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('options');

        $this->assertSame($question->statement, $question->fresh()->statement);
        $this->assertSame($question->options->toArray(), $question->options()->get()->toArray());
    }

    public function test_invalid_list_filters_and_unknown_question_ids_return_json_errors(): void
    {
        $this->authenticate('admin')->get(self::QUESTIONS.'?status=unknown&per_page=0&assessment_category_id=99999')
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'per_page', 'assessment_category_id']);
        $this->getJson(self::QUESTIONS.'/99999')->assertNotFound();
        $this->patchJson(self::QUESTIONS.'/99999', ['is_active' => false])->assertNotFound();
        $this->deleteJson(self::QUESTIONS.'/99999')->assertNotFound();
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_management_endpoints_are_restricted_to_admins(?string $role, int $status): void
    {
        if ($role !== null) {
            $this->authenticate($role);
        }

        $url = self::QUESTIONS.'/'.$this->question()->id;
        $this->get(self::CATEGORIES)->assertStatus($status)->assertJsonStructure(['message']);
        $this->getJson(self::QUESTIONS)->assertStatus($status);
        $this->postJson(self::QUESTIONS, $this->payload())->assertStatus($status);
        $this->getJson($url)->assertStatus($status);
        $this->getJson(self::QUESTIONS.'/99999')->assertStatus($status);
        $this->putJson($url, $this->payload())->assertStatus($status);
        $this->patchJson($url, ['is_active' => false])->assertStatus($status);
        $this->deleteJson($url)->assertStatus($status);
    }

    public static function unauthorizedRoles(): array
    {
        return [
            'guest' => [null, 401],
            'mahasiswa' => ['mahasiswa', 403],
            'assessor' => ['assessor', 403],
        ];
    }

    public function test_database_seeder_imports_the_likert_instrument(): void
    {
        $this->assertDatabaseCount('assessment_categories', 3);
        $this->assertDatabaseCount('assessment_questions', 50);
        $this->assertDatabaseCount('assessment_options', 250);
        $this->assertSame([
            'K01' => 17, 'K02' => 17, 'K03' => 16,
        ], AssessmentCategory::withCount('questions')->orderBy('code')->pluck('questions_count', 'code')->all());

        $questions = AssessmentQuestion::with('options')->orderBy('code')->get();
        $this->assertSame(
            array_map(fn ($number) => sprintf('CA-%03d', $number), range(1, 50)),
            $questions->pluck('code')->all(),
        );
        foreach ($questions as $question) {
            $this->assertSame([1, 2, 3, 4, 5], $question->options->pluck('value')->all());
            $this->assertSame(['Tidak Setuju', 'Cenderung Tidak Setuju', 'Netral', 'Setuju', 'Sangat Setuju'], $question->options->pluck('label')->all());
            $this->assertTrue($question->is_active);
        }
        $this->assertSame('Saya menikmati menyusun langkah logis untuk menyelesaikan masalah melalui program komputer.', $questions->first()->statement);
        $this->assertSame('Saya senang mempresentasikan alternatif solusi berdasarkan kebutuhan stakeholder.', $questions->last()->statement);
    }

    public function test_reseeding_keeps_admin_changes_even_when_the_code_is_changed(): void
    {
        $question = $this->question()->load('options');
        $newCategory = $this->category('K03');
        $options = $this->payload()['options'];
        $options[0]['label'] = 'Label hasil revisi';
        $this->authenticate('admin')->patchJson(self::QUESTIONS.'/'.$question->id, [
            'code' => 'REVISI-001',
            'statement' => 'Pernyataan hasil revisi Admin.',
            'assessment_category_id' => $newCategory->id,
            'is_active' => false,
            'options' => $options,
        ])->assertOk();

        $this->seed(AssessmentQuestionBankSeeder::class);
        $this->seed(AssessmentQuestionBankSeeder::class);

        $this->assertDatabaseCount('assessment_categories', 3);
        $this->assertDatabaseCount('assessment_questions', 50);
        $this->assertDatabaseCount('assessment_options', 250);
        $this->assertDatabaseMissing('assessment_questions', ['code' => 'CA-001']);
        $this->assertDatabaseHas('assessment_questions', [
            'id' => $question->id,
            'code' => 'REVISI-001',
            'statement' => 'Pernyataan hasil revisi Admin.',
            'assessment_category_id' => $newCategory->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('assessment_options', ['id' => $question->options[0]->id, 'label' => 'Label hasil revisi']);
    }

    private function question(string $code = 'CA-001'): AssessmentQuestion
    {
        return AssessmentQuestion::where('code', $code)->firstOrFail();
    }

    private function category(string $code): AssessmentCategory
    {
        return AssessmentCategory::where('code', $code)->firstOrFail();
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'TEST-001',
            'statement' => 'Saya tertarik mencoba peran baru dalam proyek pengembangan teknologi.',
            'assessment_category_id' => $this->category('K01')->id,
            'options' => [
                ['value' => 1, 'label' => 'Tidak Setuju'],
                ['value' => 2, 'label' => 'Cenderung Tidak Setuju'],
                ['value' => 3, 'label' => 'Netral'],
                ['value' => 4, 'label' => 'Setuju'],
                ['value' => 5, 'label' => 'Sangat Setuju'],
            ],
            'is_active' => true,
        ], $overrides);
    }
}
