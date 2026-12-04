<?php

namespace App\Models;

use Database\Factories\GymFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'city', 'address', 'website'])]
class Gym extends Model
{
    /** @use HasFactory<GymFactory> */
    use HasFactory;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function climbs(): HasMany
    {
        return $this->hasMany(Climb::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'gym_follows', 'gym_id', 'user_id')
            ->withTimestamps();
    }

    public function follows(): HasMany
    {
        return $this->hasMany(GymFollow::class);
    }

    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
        ];
    }
}
