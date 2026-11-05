<?php

namespace App\Models;

use Database\Factories\ClimbFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Climb extends Model
{
    /** @use HasFactory<ClimbFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'retired_at' => 'datetime',
        ];
    }
}
