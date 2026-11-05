<?php

namespace App\Models;

use Database\Factories\AscentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ascent extends Model
{
    /** @use HasFactory<AscentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'completed_on' => 'date',
            'attempts' => 'integer',
        ];
    }
}
