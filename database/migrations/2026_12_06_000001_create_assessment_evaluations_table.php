<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_draft_id')->constrained('assessment_drafts')->cascadeOnDelete();
            $table->unsignedInteger('submission_version')->default(1);
            $table->foreignId('assessor_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('score', 5, 2)->nullable();
            $table->text('evaluation_notes')->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('recommended_career_category_id')->nullable()->constrained('career_categories')->nullOnDelete();
            $table->foreignId('recommended_profession_id')->nullable()->constrained('professions')->nullOnDelete();
            $table->text('career_recommendation')->nullable();
            $table->text('revision_notes')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['assessment_draft_id', 'submission_version'], 'assessment_evaluations_draft_version_unique');
            $table->index(['assessor_id', 'published_at'], 'assessment_evaluations_assessor_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_evaluations');
    }
};
