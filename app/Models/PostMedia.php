<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PostMedia extends Model
{
    protected $table = 'post_media';

    protected $hidden = ['disk', 'path'];

    protected $appends = ['url', 'playback_url'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk($this->disk)->url($this->path));
    }

    public function playbackPath(): string
    {
        return $this->path.'.sdr.mp4';
    }

    protected function playbackUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->type !== 'video') {
                return null;
            }

            $disk = Storage::disk($this->disk);
            $path = $this->playbackPath();

            return $disk->exists($path) ? $disk->url($path) : null;
        });
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'duration_seconds' => 'float',
            'position' => 'integer',
        ];
    }
}
