<?php

namespace App\Models;

use Database\Factories\AscentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['completed_on', 'attempts', 'notes', 'sent'])]
class Ascent extends Model
{
    /** @use HasFactory<AscentFactory> */
    use HasFactory;

    // The maximum number of attempts allowed for an ascent.
    public const MAX_ATTEMPTS = 999;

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
            'climb_id' => 'integer',
            'completed_on' => 'date:Y-m-d',
            'attempts' => 'integer',
            'sent' => 'boolean',
        ];
    }
}
