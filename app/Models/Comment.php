<?php

namespace App\Models;

use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(CommentLike::class);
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

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'edited_at' => 'datetime',
            'liked_by_me' => 'boolean',
        ];
    }
}
