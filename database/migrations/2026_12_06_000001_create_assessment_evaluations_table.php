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
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('assessor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('score', 5, 2)->nullable();
            $table->text('evaluation_summary')->nullable();
            $table->text('feedback')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamps();

            $table->unique(['assessment_draft_id', 'version'], 'assessment_evaluations_draft_version_unique');
            $table->index(['assessor_id', 'assessment_draft_id'], 'assessment_evaluations_assessor_draft_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_evaluations');
    }
};
