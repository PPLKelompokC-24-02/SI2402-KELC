<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_academic_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->restrictOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('academic_term', 60)->nullable();
            $table->string('course_code', 50)->nullable();
            $table->string('course_name', 150);
            $table->unsignedTinyInteger('sks');
            $table->string('grade', 10);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_academic_records');
    }
};
