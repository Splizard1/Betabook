<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'gym_id', 'requester_id', 'recipient_id', 'gym_details', 'reason'])]
class GymRequest extends Model
{
    public const CREATE = 'create';

    public const CLAIM = 'claim';

    public const TRANSFER = 'transfer';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $attributes = ['status' => self::PENDING];

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'gym_details' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }
}
