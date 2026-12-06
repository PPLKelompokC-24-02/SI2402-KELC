<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assessment_evaluations')) {
            return;
        }

        // Pastikan FK assessment_draft_id dan assessor_id tetap terindeks di MySQL sebelum mengubah/menghapus index lama.
        if (Schema::hasColumn('assessment_evaluations', 'version')
            && ! Schema::hasColumn('assessment_evaluations', 'submission_version')) {
            if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_id_idx')) {
                Schema::table('assessment_evaluations', function (Blueprint $table) {
                    $table->index('assessment_draft_id', 'assessment_evaluations_draft_id_idx');
                });
            }

            if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_version_unique')) {
                Schema::table('assessment_evaluations', function (Blueprint $table) {
                    $table->dropUnique('assessment_evaluations_draft_version_unique');
                });
            }

            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('version', 'submission_version');
            });
        }

        if (Schema::hasColumn('assessment_evaluations', 'evaluation_summary')
            && ! Schema::hasColumn('assessment_evaluations', 'evaluation_notes')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('evaluation_summary', 'evaluation_notes');
            });
        }

        if (Schema::hasColumn('assessment_evaluations', 'recommendations')
            && ! Schema::hasColumn('assessment_evaluations', 'career_recommendation')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('recommendations', 'career_recommendation');
            });
        }

        Schema::table('assessment_evaluations', function (Blueprint $table) {
            if (! Schema::hasColumn('assessment_evaluations', 'recommended_career_category_id')) {
                $table->foreignId('recommended_career_category_id')
                    ->nullable()
                    ->after('feedback')
                    ->constrained('career_categories')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('assessment_evaluations', 'recommended_profession_id')) {
                $table->foreignId('recommended_profession_id')
                    ->nullable()
                    ->after('recommended_career_category_id')
                    ->constrained('professions')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('assessment_evaluations', 'revision_notes')) {
                $table->text('revision_notes')->nullable()->after('career_recommendation');
            }

            if (! Schema::hasColumn('assessment_evaluations', 'evaluated_at')) {
                $table->timestamp('evaluated_at')->nullable()->after('revision_notes');
            }

            if (! Schema::hasColumn('assessment_evaluations', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('evaluated_at');
            }
        });

        if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_version_unique')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->unique(['assessment_draft_id', 'submission_version'], 'assessment_evaluations_draft_version_unique');
            });
        }

        if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_assessor_published_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->index(['assessor_id', 'published_at'], 'assessment_evaluations_assessor_published_idx');
            });
        }

        if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_assessor_draft_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->dropIndex('assessment_evaluations_assessor_draft_idx');
            });
        }

        if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_id_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->dropIndex('assessment_evaluations_draft_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('assessment_evaluations')) {
            return;
        }

        if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_assessor_draft_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->index(['assessor_id', 'assessment_draft_id'], 'assessment_evaluations_assessor_draft_idx');
            });
        }

        if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_assessor_published_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->dropIndex('assessment_evaluations_assessor_published_idx');
            });
        }

        if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_version_unique')) {
            if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_id_idx')) {
                Schema::table('assessment_evaluations', function (Blueprint $table) {
                    $table->index('assessment_draft_id', 'assessment_evaluations_draft_id_idx');
                });
            }

            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->dropUnique('assessment_evaluations_draft_version_unique');
            });
        }

        Schema::table('assessment_evaluations', function (Blueprint $table) {
            if (Schema::hasColumn('assessment_evaluations', 'recommended_profession_id')) {
                $table->dropConstrainedForeignId('recommended_profession_id');
            }
            if (Schema::hasColumn('assessment_evaluations', 'recommended_career_category_id')) {
                $table->dropConstrainedForeignId('recommended_career_category_id');
            }
            foreach (['revision_notes', 'evaluated_at', 'published_at'] as $col) {
                if (Schema::hasColumn('assessment_evaluations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (Schema::hasColumn('assessment_evaluations', 'submission_version')
            && ! Schema::hasColumn('assessment_evaluations', 'version')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('submission_version', 'version');
            });
        }

        if (Schema::hasColumn('assessment_evaluations', 'evaluation_notes')
            && ! Schema::hasColumn('assessment_evaluations', 'evaluation_summary')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('evaluation_notes', 'evaluation_summary');
            });
        }

        if (Schema::hasColumn('assessment_evaluations', 'career_recommendation')
            && ! Schema::hasColumn('assessment_evaluations', 'recommendations')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->renameColumn('career_recommendation', 'recommendations');
            });
        }

        if (! Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_version_unique')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->unique(['assessment_draft_id', 'version'], 'assessment_evaluations_draft_version_unique');
            });
        }

        if (Schema::hasIndex('assessment_evaluations', 'assessment_evaluations_draft_id_idx')) {
            Schema::table('assessment_evaluations', function (Blueprint $table) {
                $table->dropIndex('assessment_evaluations_draft_id_idx');
            });
        }
    }
};
