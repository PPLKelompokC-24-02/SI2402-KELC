<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('seed_key', 50)->nullable()->unique();
            $table->foreignId('assessment_category_id')->constrained()->restrictOnDelete();
            $table->text('statement');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('assessment_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_question_id')->constrained()->restrictOnDelete();
            $table->string('label', 150);
            $table->unsignedTinyInteger('value');
            $table->timestamps();

            $table->unique(['assessment_question_id', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_options');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('assessment_categories');
    }
};
