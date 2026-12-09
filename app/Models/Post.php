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
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @property int|null $gym_id
 * @property int|null $climb_id
 * @property bool $is_beta_request
 * @property string|null $youtube_video_id
 */
#[ObservedBy([PostObserver::class])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public const PUBLIC_RELATIONS = [
        'user:id,name',
        'user.profile:user_id,profile_picture_path',
        'gym:id,name,city',
        'climb:'.Climb::TAG_COLUMNS,
        'climb.gym:'.Climb::TAG_GYM_COLUMNS,
        'media',
    ];

    #[Scope]
    protected function forPublicFeed(Builder $query, ?User $viewer): void
    {
        $query->select(['posts.id', 'posts.user_id', 'posts.gym_id', 'posts.climb_id', 'posts.body', 'posts.is_beta_request', 'posts.youtube_video_id', 'posts.created_at', 'posts.updated_at'])
            ->with(self::PUBLIC_RELATIONS)
            ->withCount(['likes', 'comments'])
            ->withExists(self::viewerActivity($viewer))
            ->latest()
            ->latest('id');
    }

    // This scope is used to filter posts for the "following" feed, which includes posts from the viewer, users they follow, and gyms they follow.
    #[Scope]
    protected function forFollowing(Builder $query, User $viewer): void
    {
        $followedUsers = $viewer->following()->select('users.id')->toBase();
        $followedGyms = $viewer->followedGyms()->select('gyms.id')->toBase();

        $query->where(function (Builder $posts) use ($viewer, $followedUsers, $followedGyms): void {
            $posts->where('user_id', $viewer->id)
                ->orWhereIn('user_id', $followedUsers)
                ->orWhere(fn (Builder $atGyms) => $atGyms->atGyms($followedGyms));
        });
    }

    #[Scope]
    protected function atGyms(Builder $query, array|QueryBuilder $gymIds): void
    {
        $query->where(fn (Builder $posts) => $posts->whereIn('gym_id', $gymIds)
            ->orWhereHas('climb', fn (Builder $climbs) => $climbs->whereIn('gym_id', $gymIds)));
    }

    private static function viewerActivity(?User $viewer): array
    {
        return [
            'likes as liked_by_me' => fn (Builder $likes): Builder => $likes->where('user_id', $viewer?->id),
            'saves as saved_by_me' => fn (Builder $saves): Builder => $saves->where('user_id', $viewer?->id),
        ];
    }

    public function loadViewerActivity(?User $viewer): static
    {
        return $this->loadExists(self::viewerActivity($viewer));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function climb(): BelongsTo
    {
        return $this->belongsTo(Climb::class);
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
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

    public function saves(): HasMany
    {
        return $this->hasMany(PostSave::class);
    }

    public function likedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'likes')->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'climb_id' => 'integer',
            'gym_id' => 'integer',
            'is_beta_request' => 'boolean',
            'liked_by_me' => 'boolean',
            'saved_by_me' => 'boolean',
        ];
    }
}
