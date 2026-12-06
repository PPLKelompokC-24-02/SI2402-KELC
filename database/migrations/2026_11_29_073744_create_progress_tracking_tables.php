<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel progress_checklist_items — daftar master aktivitas checklist.
     * Tabel student_progress_checks — status centang per mahasiswa.
     *
     * Sesuai PRD Tabel 7: progress_checklist_items & student_progress_checks.
     */
    public function up(): void
    {
        Schema::create('progress_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->string('group_key', 60);            // key unik kelompok, misal: career_assessment
            $table->string('group_label');              // label tampilan kelompok
            $table->string('group_description')->nullable();
            $table->unsignedTinyInteger('group_order')->default(0); // urutan tampil kelompok
            $table->string('title');                    // nama aktivitas
            $table->unsignedSmallInteger('sort_order')->default(0); // urutan dalam kelompok
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['group_key', 'sort_order']);
            $table->index('is_active');
        });

        Schema::create('student_progress_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('checklist_item_id')
                ->constrained('progress_checklist_items')
                ->cascadeOnDelete();
            $table->boolean('is_completed')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'checklist_item_id']); // AC-08: satu record per mahasiswa per item
            $table->index(['user_id', 'is_completed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_progress_checks');
        Schema::dropIfExists('progress_checklist_items');
    }
};
