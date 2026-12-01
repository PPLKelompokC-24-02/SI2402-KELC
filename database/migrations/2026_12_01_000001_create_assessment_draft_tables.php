<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('DRAFT')->index();
            $table->foreignId('last_question_id')->nullable()->constrained('assessment_questions')->nullOnDelete();
            $table->timestamp('last_saved_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_draft_id')->constrained('assessment_drafts')->cascadeOnDelete();
            $table->foreignId('assessment_question_id')->constrained('assessment_questions')->restrictOnDelete();
            $table->foreignId('assessment_option_id')->constrained('assessment_options')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['assessment_draft_id', 'assessment_question_id'], 'assessment_answers_draft_question_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_answers');
        Schema::dropIfExists('assessment_drafts');
    }
};
