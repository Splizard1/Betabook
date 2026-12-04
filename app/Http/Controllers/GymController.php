<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGymRequest;
use App\Http\Requests\UpdateGymRequest;
use App\Models\Gym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GymController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = Gym::query()->withCount([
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
            $query->where('owner_id', $filters['owner_id']);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
    }

    public function show(Gym $gym): JsonResponse
    {
        return response()->json($gym->loadCount([
            'climbs',
            'followers',
            'climbs as active_climbs_count' => fn (Builder $climbs): Builder => $climbs->whereNull('retired_at'),
        ]));
    }

    public function store(StoreGymRequest $request): JsonResponse
    {
        $data = $request->validated();
        $gym = new Gym($request->safe()->only(['name', 'city', 'address', 'website']));
        $gym->owner_id = array_key_exists('owner_id', $data) ? $data['owner_id'] : $request->user()->id;
        $gym->save();

        return $this->show($gym->refresh())->setStatusCode(201);
    }

    public function update(UpdateGymRequest $request, Gym $gym): JsonResponse
    {
        $data = $request->validated();
        $gym->fill($request->safe()->only(['name', 'city', 'address', 'website']));

        if (array_key_exists('owner_id', $data)) {
            $gym->owner_id = $data['owner_id'];
        }

        $gym->save();

        return $this->show($gym);
    }
}
