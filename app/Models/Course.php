<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'code',
        'name',
        'sks',
        'semester',
        'description',
        'career_category_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sks' => 'integer',
            'semester' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function careerCategory(): BelongsTo
    {
        return $this->belongsTo(CareerCategory::class);
    }

    public function professions(): BelongsToMany
    {
        return $this->belongsToMany(Profession::class, 'course_profession')->withTimestamps();
    }

    public function academicRecords(): HasMany
    {
        return $this->hasMany(StudentAcademicRecord::class);
    }

    /**
     * Memeriksa apakah mata kuliah telah direferensikan dalam data akademik mahasiswa (US-04).
     * Mata kuliah yang sudah memiliki riwayat akademik otomatis terlindungi dari penghapusan fisik
     * dan hanya dapat dinonaktifkan.
     */
    public function isReferencedInAcademics(): bool
    {
        return $this->academicRecords()->exists();
    }
}
