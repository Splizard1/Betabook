<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GymFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'city', 'address', 'website', 'postcode', 'latitude', 'longitude'])]
#[Hidden(['latitude', 'longitude', 'wall_layout'])]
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

    public function layoutLevels(): array
    {
        // Layouts saved before levels were introduced belong to the ground floor.
        return $this->wall_layout['levels'] ?? [[
            'id' => 1,
            'name' => 'Ground floor',
            'walls' => $this->wall_layout['walls'] ?? [],
        ]];
    }

    public function monthlyLeaders(CarbonImmutable $month): Collection
    {
        // Count each send once per climb, even if a member logged it several times.
        return DB::table('ascents')
            ->join('climbs', 'climbs.id', '=', 'ascents.climb_id')
            ->join('users', 'users.id', '=', 'ascents.user_id')
            ->where('climbs.gym_id', $this->id)
            ->where('ascents.sent', true)
            ->where('users.show_on_gym_leaderboards', true)
            ->whereNotNull('users.email_verified_at')
            ->where('ascents.completed_on', '>=', $month->toDateString())
            ->where('ascents.completed_on', '<', $month->addMonth()->toDateString())
            ->select('users.id', 'users.name')
            ->selectRaw('COUNT(DISTINCT ascents.climb_id) as climbs_completed')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('climbs_completed')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->limit(3)
            ->get();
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

    protected function casts(): array
    {
        return ['wall_layout' => 'array'];
    }
}
