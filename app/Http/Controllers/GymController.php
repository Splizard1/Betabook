<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGymRequest;
use App\Models\Gym;
use App\Services\PostcodeLookup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GymController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = Gym::query()->with('owners:id,name')->withCount([
            'climbs',
            'followers',
            'climbs as active_climbs_count' => fn (Builder $climbs): Builder => $climbs->whereNull('retired_at'),
        ]);

        if (isset($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $matches) use ($search): void {
                $matches->whereLike('name', $search)->orWhereLike('city', $search);
            });
        }

        if (isset($filters['city'])) {
            $query->whereLike('city', '%'.$filters['city'].'%');
        }

        if (isset($filters['owner_id'])) {
            $query->whereHas('owners', fn (Builder $owners) => $owners->whereKey((int) $filters['owner_id']));
        }

        return $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()
            ->through(fn (Gym $gym): Gym => $this->withOwnership($gym));
    }

    public function show(Gym $gym): JsonResponse
    {
        $gym->load('owners:id,name')->loadCount([
            'climbs',
            'followers',
            'climbs as active_climbs_count' => fn (Builder $climbs): Builder => $climbs->whereNull('retired_at'),
        ]);

        return response()->json($this->withOwnership($gym));
    }

    public function update(UpdateGymRequest $request, Gym $gym, PostcodeLookup $postcodes): JsonResponse
    {
        $details = $request->validated();

        if (array_key_exists('postcode', $details)) {
            $location = $details['postcode'] === null
                ? ['postcode' => null, 'latitude' => null, 'longitude' => null]
                : $postcodes->lookup($details['postcode']);
            $details = array_replace($details, $location);
        }

        $gym = DB::transaction(function () use ($details, $gym): Gym {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);
            $gym->update($details);

            return $gym;
        }, 3);

        return $this->show($gym);
    }

    private function withOwnership(Gym $gym): Gym
    {
        $gym->owners->makeHidden('pivot');

        return $gym->append('owner_id');
    }
}
