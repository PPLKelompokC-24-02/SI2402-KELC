<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentCategory extends Model
{
    protected $fillable = ['code', 'name', 'description'];

    public function questions(): HasMany
    {
        return $this->hasMany(AssessmentQuestion::class);
    }
}
