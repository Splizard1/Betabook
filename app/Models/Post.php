<?php

namespace App\Models;

use App\Observers\PostObserver;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy([PostObserver::class])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    #[Scope]
    protected function forPublicFeed(Builder $query, ?User $viewer): void
    {
        $query->select(['id', 'user_id', 'climb_id', 'body', 'created_at'])
            ->with([
                'user:id,name',
                'climb:id,gym_id,grade,grade_system,colour,retired_at',
                'media',
            ])
            ->withCount(['likes', 'comments'])
            ->withLikedByMe($viewer)
            ->latest()
            ->latest('id');
    }

    #[Scope]
    protected function withLikedByMe(Builder $query, ?User $viewer): void
    {
        $query->withExists([
            'likes as liked_by_me' => fn (Builder $likes): Builder => $likes->where('user_id', $viewer?->id),
        ]);
    }

    public function loadLikedByMe(?User $viewer): static
    {
        return $this->loadExists([
            'likes as liked_by_me' => fn (Builder $likes): Builder => $likes->where('user_id', $viewer?->id),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function climb(): BelongsTo
    {
        return $this->belongsTo(Climb::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(PostMedia::class)->orderBy('position')->orderBy('id');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    public function likedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'likes')->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'climb_id' => 'integer',
            'liked_by_me' => 'boolean',
        ];
    }
}
