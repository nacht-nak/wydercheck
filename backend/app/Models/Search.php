<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A weather lookup, stored in the app database (Supabase Postgres in production).
 */
#[Fillable(['query', 'name', 'region', 'country', 'latitude', 'longitude', 'temperature', 'units', 'condition'])]
class Search extends Model
{
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'temperature' => 'float',
        ];
    }
}
