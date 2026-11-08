<?php

namespace App\Models;

use Database\Factories\AscentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ascent extends Model
{
    /** @use HasFactory<AscentFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function climb(): BelongsTo
    {
        return $this->belongsTo(Climb::class);
    }

    protected function casts(): array
    {
        return [
            'completed_on' => 'date',
            'attempts' => 'integer',
        ];
    }
}
