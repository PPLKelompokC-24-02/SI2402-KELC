<?php

namespace Tests\Feature;

use App\Models\AssessmentQuestion;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use PHPUnit\Framework\Attributes\DataProvider;

class AssessmentQuestionWebTest extends ApiTestCase
{
    private const PAGE = '/admin/assessment/questions';

    private const QUESTIONS = '/api/admin/assessment/questions';

    public function test_admin_navigation_opens_assessment_pages_in_the_shared_layout(): void
    {
        $question = AssessmentQuestion::firstOrFail();
        $this->actingAs($this->user('admin'), 'web')->get('/home')
            ->assertSee('href="'.url(self::PAGE).'"', false);

        $this->get(self::PAGE)->assertOk()->assertViewIs('admin.assessment.index')
            ->assertSee('Manajemen Career Assessment')->assertSee('Jumlah Pilihan')
            ->assertSee('aria-current="page"', false)->assertSee('data-sidebar-toggle', false)
            ->assertSee($this->user('admin')->email)
            ->assertSee('data-questions-url="'.self::QUESTIONS.'"', false);

        $this->get(self::PAGE.'/create')->assertOk()->assertViewIs('admin.assessment.form')
            ->assertSee('Simpan Soal')->assertSee('Label untuk nilai 1')->assertSee('Label untuk nilai 5')
            ->assertSee('data-method="POST"', false)->assertSee('aria-current="page"', false);
        $this->get(self::PAGE.'/'.$question->id)->assertOk()->assertViewIs('admin.assessment.show')
            ->assertSee('Tanggal Dibuat')->assertSee('Tanggal Diperbarui');
        $this->get(self::PAGE.'/'.$question->id.'/edit')->assertOk()->assertViewIs('admin.assessment.form')
            ->assertSee('Simpan Perubahan')->assertSee('data-method="PUT"', false)
            ->assertSee('href="'.url(self::PAGE.'/'.$question->id).'"', false);
    }

    public function test_session_api_provides_option_counts_and_orders_recent_changes_for_the_list(): void
    {
        $admin = $this->user('admin');
        $listResponse = $this->actingAs($admin, 'web')->withHeader('Referer', url(self::PAGE))
            ->getJson(self::QUESTIONS.'?sort=recent');
        $listResponse->assertOk()->assertJsonPath('meta.total', 50)
            ->assertJsonPath('data.0.code', 'CA-050')->assertJsonPath('data.0.options_count', 5);
        $this->assertContains(EnsureFrontendRequestsAreStateful::class, app('router')->getRoutes()
            ->getByName('api.admin.assessment.questions.index')->gatherMiddleware());

        $question = AssessmentQuestion::with('options')->where('code', 'CA-001')->firstOrFail();
        $options = $question->options->map->only(['value', 'label'])->all();
        $options[0]['label'] = 'Label diperbarui';
        $this->travel(2)->minutes();
        $this->patchJson(self::QUESTIONS.'/'.$question->id, ['options' => $options])->assertOk()
            ->assertJsonPath('data.options.0.label', 'Label diperbarui')
            ->assertJsonPath('data.options.0.id', $question->options[0]->id);
        $this->assertTrue($question->fresh()->updated_at->greaterThan($question->updated_at));
        $this->getJson(self::QUESTIONS.'?sort=recent')->assertOk()->assertJsonPath('data.0.id', $question->id);
    }

    #[DataProvider('nonAdminSessions')]
    public function test_web_pages_are_admin_only(?string $role): void
    {
        if ($role !== null) {
            $this->actingAs($this->user($role), 'web');
        }

        foreach (['', '/create', '/1', '/1/edit'] as $path) {
            $response = $this->get(self::PAGE.$path);
            if ($role === null) {
                $response->assertRedirect(route('login'));
            } else {
                $response->assertForbidden();
            }
        }
    }

    public static function nonAdminSessions(): array
    {
        return [[null], ['mahasiswa'], ['assessor']];
    }
}
