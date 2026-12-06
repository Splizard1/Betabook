<?php

namespace App\Models;

use Database\Factories\GymFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'city', 'address', 'website', 'postcode', 'latitude', 'longitude'])]
#[Hidden(['latitude', 'longitude'])]
class Gym extends Model
{
    /** @use HasFactory<GymFactory> */
    use HasFactory;

    public function owners(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'gym_owners')->withTimestamps()
            ->orderByPivot('created_at')->orderBy('users.id');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owners()->whereKey($user->id)->exists();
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

    protected function ownerId(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->owners->first()?->id);
    }
}
