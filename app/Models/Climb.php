<?php

namespace App\Models;

use Database\Factories\ClimbFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Climb extends Model
{
    /** @use HasFactory<ClimbFactory> */
    use HasFactory;

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function ascents(): HasMany
    {
        return $this->hasMany(Ascent::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function climbers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ascents')
            ->withPivot(['id', 'completed_on', 'attempts', 'notes'])
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'retired_at' => 'datetime',
        ];
    }
}
