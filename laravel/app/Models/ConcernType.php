<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A concern citizens can pick inside a category. Reports store the concern as
 * text, so renaming or deleting a type never changes existing reports.
 */
class ConcernType extends Model
{
    const CATEGORIES = CitizenReport::CATEGORIES;

    protected $fillable = ['category', 'name', 'description', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
