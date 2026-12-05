<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_drafts', function (Blueprint $table) {
            $table->foreignId('assessor_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1)->after('status');
            $table->timestamp('submitted_at')->nullable()->after('last_saved_at');
            $table->text('revision_notes')->nullable()->after('submitted_at');
            $table->timestamp('published_at')->nullable()->after('revision_notes');
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();

            $table->index(['assessor_id', 'status']);
        });

        Schema::create('submission_answer_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_draft_id')->constrained('assessment_drafts')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('assessment_question_id')->constrained('assessment_questions')->restrictOnDelete();
            $table->foreignId('assessment_option_id')->constrained('assessment_options')->restrictOnDelete();
            $table->string('question_code', 50);
            $table->string('category_name', 150);
            $table->text('question_statement');
            $table->string('option_label', 150);
            $table->unsignedTinyInteger('option_value');
            $table->timestamps();

            $table->unique(
                ['assessment_draft_id', 'version', 'assessment_question_id'],
                'sub_ans_snap_draft_ver_question_unique'
            );
        });

        Schema::create('submission_academic_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_draft_id')->constrained('assessment_drafts')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('student_academic_record_id')->nullable()->constrained('student_academic_records')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('academic_term', 60)->nullable();
            $table->string('course_code', 50)->nullable();
            $table->string('course_name', 150);
            $table->unsignedTinyInteger('sks');
            $table->string('grade', 10);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['assessment_draft_id', 'version', 'semester'], 'sub_acad_snap_draft_ver_sem_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_academic_snapshots');
        Schema::dropIfExists('submission_answer_snapshots');

        Schema::table('assessment_drafts', function (Blueprint $table) {
            $table->dropIndex(['assessor_id', 'status']);
            $table->dropConstrainedForeignId('published_by');
            $table->dropConstrainedForeignId('assessor_id');
            $table->dropColumn(['version', 'submitted_at', 'revision_notes', 'published_at']);
        });
    }
};
