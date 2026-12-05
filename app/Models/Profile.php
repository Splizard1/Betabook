<?php

namespace App\Models;

use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['bio', 'climbing_grade', 'climbing_since'])]
#[Hidden(['profile_picture_path'])]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    protected $appends = ['profile_picture_url'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function profilePictureUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->profile_picture_path
            ? Storage::disk('public')->url($this->profile_picture_path)
            : null);
    }

    protected function casts(): array
    {
        return [
            'climbing_since' => 'date',
        ];
    }
}
