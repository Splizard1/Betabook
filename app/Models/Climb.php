<?php

namespace App\Models;

use Database\Factories\ClimbFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['grade', 'grade_system', 'colour'])]
class Climb extends Model
{
    /** @use HasFactory<ClimbFactory> */
    use HasFactory;

    public const TAG_COLUMNS = 'id,gym_id,grade,grade_system,colour,retired_at,layout_position';

    public const TAG_GYM_COLUMNS = 'id,name,city,wall_layout';

    protected $appends = ['layout_location'];

    protected function layoutLocation(): Attribute
    {
        return Attribute::get(function (): ?array {
            $position = $this->layout_position;
            // Tag queries eager-load the gym so resolving a location never runs extra queries.
            if (! $position || ! $this->relationLoaded('gym') || ! $this->gym) {
                return null;
            }

            $levelId = $position['level_id'] ?? 1;
            foreach ($this->gym->layoutLevels() as $level) {
                if ($level['id'] === $levelId) {
                    return ['level' => $level['name']];
                }
            }

            return null;
        });
    }

    /**
     * @param  array{gym_id?: int|string|null, grade?: string|null, grade_system?: string|null, colour?: string|null, status?: string|null}  $filters
     */
    #[Scope]
    protected function filtered(Builder $query, array $filters): void
    {
        foreach (['gym_id', 'grade', 'grade_system', 'colour'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $status = $filters['status'] ?? 'active';

        if ($status === 'active') {
            $query->whereNull('retired_at');
        } elseif ($status === 'retired') {
            $query->whereNotNull('retired_at');
        }
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function ascents(): HasMany
    {
        return $this->hasMany(Ascent::class);
    }

    public function sentAscents(): HasMany
    {
        return $this->ascents()->where('sent', true);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function climbers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ascents')
            ->wherePivot('sent', true)
            ->withPivot(['id', 'completed_on', 'attempts', 'notes'])
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'retired_at' => 'datetime',
            'layout_position' => 'array',
        ];
    }
}
