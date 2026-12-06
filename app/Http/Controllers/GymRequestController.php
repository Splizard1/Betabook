<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGymRequest;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Services\PostcodeLookup;
use App\Services\ReviewGymRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GymRequestController extends Controller
{
    private const RELATIONS = ['gym:id,name,city', 'requester:id,name', 'recipient:id,name'];

    public function index(Request $request): LengthAwarePaginator
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([GymRequest::PENDING, GymRequest::APPROVED, GymRequest::REJECTED])],
            'type' => ['nullable', Rule::in([GymRequest::CREATE, GymRequest::CLAIM, GymRequest::TRANSFER])],
            'mine' => ['sometimes', 'boolean'],
        ]);

        $query = GymRequest::query()->with(self::RELATIONS);

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! $request->boolean('mine') && Gate::allows('review', GymRequest::class)) {
            $query->where('status', $filters['status'] ?? GymRequest::PENDING);
        } else {
            $userId = $request->user()->id;
            $query->where(function (Builder $requests) use ($userId): void {
                $requests->where('requester_id', $userId)->orWhere('recipient_id', $userId);
            });

            if (isset($filters['status'])) {
                $query->where('status', $filters['status']);
            }
        }

        return $query->latest('id')->paginate(20)->withQueryString();
    }

    public function store(StoreGymRequest $request, PostcodeLookup $postcodes): JsonResponse
    {
        $details = $request->safe()->only(['name', 'city', 'address', 'website'])
            + $postcodes->lookup($request->validated('postcode'));

        $gymRequest = GymRequest::create([
            'type' => GymRequest::CREATE,
            'requester_id' => $request->user()->id,
            'gym_details' => $details,
            'reason' => $request->validated('reason'),
        ]);

        return response()->json($gymRequest->refresh()->load(self::RELATIONS), 202);
    }

    public function claim(Request $request, Gym $gym): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $user = $request->user();

        $gymRequest = DB::transaction(function () use ($gym, $user, $data): GymRequest {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            abort_if($gym->isOwnedBy($user), 409, 'You already own this gym.');

            return GymRequest::query()->where('status', GymRequest::PENDING)->firstOrCreate([
                'type' => GymRequest::CLAIM,
                'gym_id' => $gym->id,
                'requester_id' => $user->id,
            ], ['reason' => $data['reason'] ?? null]);
        }, 3);

        return response()->json($gymRequest->refresh()->load(self::RELATIONS), 202);
    }

    public function transfer(Request $request, Gym $gym): JsonResponse
    {
        Gate::authorize('transfer', $gym);

        $user = $request->user();
        $data = $request->validate([
            'recipient_id' => [
                'bail', 'required', 'integer', Rule::notIn([$user->id]),
                Rule::exists('users', 'id')->whereNotNull('email_verified_at'),
            ],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $gymRequest = DB::transaction(function () use ($gym, $user, $data): GymRequest {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('transfer', $gym);

            $gymRequest = GymRequest::query()->where('status', GymRequest::PENDING)->firstOrCreate([
                'type' => GymRequest::TRANSFER,
                'gym_id' => $gym->id,
                'requester_id' => $user->id,
            ], [
                'recipient_id' => $data['recipient_id'],
                'reason' => $data['reason'] ?? null,
            ]);

            abort_unless((int) $gymRequest->recipient_id === (int) $data['recipient_id'], 409, 'You already have a pending transfer for this gym.');

            return $gymRequest;
        }, 3);

        return response()->json($gymRequest->refresh()->load(self::RELATIONS), 202);
    }

    public function update(Request $request, int $gymRequest, ReviewGymRequest $review): JsonResponse
    {
        Gate::authorize('review', GymRequest::class);

        $data = $request->validate([
            'status' => ['required', Rule::in([GymRequest::APPROVED, GymRequest::REJECTED])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $gymRequest = $review->handle($gymRequest, $request->user(), $data['status'], $data['review_note'] ?? null);

        return response()->json($gymRequest->load(self::RELATIONS));
    }
}
