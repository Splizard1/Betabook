<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListClimbsRequest;
use App\Http\Requests\StoreClimbRequest;
use App\Http\Requests\UpdateClimbRequest;
use App\Models\Climb;
use App\Models\Gym;
use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ClimbController extends Controller
{
    public function index(ListClimbsRequest $request): LengthAwarePaginator
    {
        return Climb::query()->filtered($request->validated())
            ->with('gym:' . Climb::TAG_GYM_COLUMNS)->withCount(['posts', 'sentAscents as ascents_count'])
            ->latest()->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Climb $climb): JsonResponse
    {
        return response()->json(
            $climb->load('gym:' . Climb::TAG_GYM_COLUMNS)->loadCount(['posts', 'sentAscents as ascents_count'])
        );
    }

    public function store(StoreClimbRequest $request, Gym $gym): JsonResponse
    {
        $climb = DB::transaction(function () use ($request, $gym): Climb {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('create', [Climb::class, $gym]);

            $climb = $gym->climbs()->create($request->safe()->only(['grade', 'grade_system', 'colour']));

            // Publish the announcement in the same submission as the new climb.
            $post = new Post;
            $post->user()->associate($request->user());
            $post->gym()->associate($gym);
            $post->body = 'New climb set. Tried it yet? Let us know what you think.';
            $climb->posts()->save($post);

            return $climb;
        }, 3);

        return $this->show($climb->refresh())->setStatusCode(201);
    }

    public function update(UpdateClimbRequest $request, Climb $climb): JsonResponse
    {
        $climb = DB::transaction(function () use ($request, $climb): Climb {
            $gym = Gym::query()->lockForUpdate()->findOrFail($climb->gym_id);
            $climb = $gym->climbs()->lockForUpdate()->findOrFail($climb->id);
            $climb->setRelation('gym', $gym);
            Gate::authorize('update', $climb);

            $climb->fill($request->safe()->only(['grade', 'grade_system', 'colour']));

            if ($request->has('retired')) {
                $climb->retired_at = $request->boolean('retired') ? ($climb->retired_at ?? now()) : null;
            }

            $climb->save();

            return $climb;
        }, 3);

        return $this->show($climb);
    }
}
