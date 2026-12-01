<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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

    /**
     * Memeriksa apakah mata kuliah telah direferensikan dalam data akademik mahasiswa (US-04).
     *
     * Catatan:
     * Pada fase Sprint 2 ini (US-02), struktur tabel/relasi data akademik mahasiswa belum dibuat.
     * Method ini mengembalikan false secara default agar tidak mengakses relasi atau tabel yang belum ada,
     * serta memastikan mata kuliah baru/uji coba dapat dihapus oleh Admin jika diperlukan.
     *
     * Ketika US-04 diimplementasikan:
     * Hubungkan method ini dengan relasi/tabel data akademik mahasiswa (misalnya: return $this->academicRecords()->exists();)
     * sehingga mata kuliah yang sudah memiliki riwayat akademik otomatis terlindungi dari penghapusan fisik
     * dan hanya dapat dinonaktifkan.
     */
    public function isReferencedInAcademics(): bool
    {
        return false;
    }
}
