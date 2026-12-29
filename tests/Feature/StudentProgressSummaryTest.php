<?php

namespace Tests\Feature;

use App\Models\ProgressChecklistItem;
use App\Models\StudentProgressCheck;

class StudentProgressSummaryTest extends ApiTestCase
{
    public function test_ajax_summary_matches_the_reloaded_page_for_each_group(): void
    {
        $student = $this->user();
        $this->actingAs($student, 'web');

        $items = ProgressChecklistItem::active()->ordered()->get();
        $inactive = $items->first()->replicate();
        $inactive->is_active = false;
        $inactive->save();
        StudentProgressCheck::create([
            'user_id' => $student->id,
            'checklist_item_id' => $inactive->id,
            'is_completed' => true,
        ]);

        $groups = $items->groupBy('group_key');
        $first = $groups->first()->first();
        $last = $groups->last()->first();

        foreach ([$first, $last, $first, $last] as $item) {
            $response = $this->postJson(route('progress.toggle', $item))->assertOk();
            $page = $this->get(route('progress.index'))->assertOk();
            $group = $page->viewData('groups')->firstWhere('key', $item->group_key);

            $response->assertJsonPath('group_key', $group['key'])
                ->assertJsonPath('group_pct', $group['percentage'])
                ->assertJsonPath('group_completed', $group['completed'])
                ->assertJsonPath('overall_pct', $page->viewData('overallPct'))
                ->assertJsonPath('completed_items', $page->viewData('completedItems'))
                ->assertJsonPath('pending_items', $page->viewData('pendingItems'))
                ->assertJsonPath('total_items', $page->viewData('totalItems'));

            foreach ($page->viewData('groups') as $summaryGroup) {
                $page->assertSee(
                    'class="progress-summary-item" data-group-key="'.$summaryGroup['key'].'"',
                    false
                );
            }
        }
    }
}
