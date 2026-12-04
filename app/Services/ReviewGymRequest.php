<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewGymRequest
{
    public function handle(int $gymRequestId, User $reviewer, string $status, ?string $note): GymRequest
    {
        return DB::transaction(function () use ($gymRequestId, $reviewer, $status, $note): GymRequest {
            $gymRequest = GymRequest::query()->lockForUpdate()->findOrFail($gymRequestId);

            if ($gymRequest->status === $status) {
                return $gymRequest;
            }

            abort_unless($gymRequest->status === GymRequest::PENDING, 409, 'This gym request has already been reviewed.');

            if ($status === GymRequest::APPROVED) {
                $this->approve($gymRequest);
            }

            $gymRequest->status = $status;
            $gymRequest->reviewed_by = $reviewer->id;
            $gymRequest->reviewed_at = now();
            $gymRequest->review_note = $note;
            $gymRequest->save();

            return $gymRequest;
        }, 3);
    }

    private function approve(GymRequest $gymRequest): void
    {
        $recipient = User::query()->lockForUpdate()->findOrFail($gymRequest->recipient_id ?? $gymRequest->requester_id);
        abort_unless($recipient->hasVerifiedEmail(), 409, 'The owner must have a verified email address.');

        if ($gymRequest->type === GymRequest::CREATE) {
            $gym = Gym::create($gymRequest->gym_details);
            $gymRequest->gym()->associate($gym);
            $gym->owners()->attach($recipient->id);

            return;
        }

        $gym = Gym::query()->lockForUpdate()->findOrFail($gymRequest->gym_id);

        if ($gymRequest->type === GymRequest::TRANSFER) {
            $detached = $gym->owners()->detach($gymRequest->requester_id);
            abort_unless($detached === 1, 409, 'The requester no longer owns this gym.');
        }

        $gym->owners()->syncWithoutDetaching([$recipient->id]);
    }
}
