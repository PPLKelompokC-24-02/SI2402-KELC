<?php

namespace Database\Seeders;

use App\Models\AssessmentCategory;
use App\Models\AssessmentQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AssessmentQuestionBankSeeder extends Seeder
{
    public function run(): void
    {
        $bank = require __DIR__.'/data/assessment-question-bank.php';

        DB::transaction(function () use ($bank) {
            foreach ($bank['categories'] as $categoryCode => $data) {
                $category = AssessmentCategory::firstOrCreate(['code' => $categoryCode], ['name' => $data['name']]);

                foreach ($data['questions'] as $code => $statement) {
                    // The original code remains the seed identity even when an admin renames the question.
                    $question = AssessmentQuestion::firstOrCreate(['seed_key' => $code], [
                        'code' => $code,
                        'statement' => $statement,
                        'assessment_category_id' => $category->id,
                    ]);

                    if ($question->wasRecentlyCreated) {
                        $question->options()->createMany($bank['options']);
                    }
                }
            }
        });
    }
}
