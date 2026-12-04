<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListClimbsRequest;
use App\Http\Requests\StoreClimbRequest;
use App\Http\Requests\UpdateClimbRequest;
use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

class ClimbController extends Controller
{
    public function index(ListClimbsRequest $request): LengthAwarePaginator
    {
        return Climb::query()->filtered($request->validated())
            ->with('gym:id,name,city')->withCount(['posts', 'ascents'])
            ->latest()->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Climb $climb): JsonResponse
    {
        return response()->json(
            $climb->load('gym:id,name,city')->loadCount(['posts', 'ascents'])
        );
    }

    public function store(StoreClimbRequest $request, Gym $gym): JsonResponse
    {
        $climb = $gym->climbs()->create($request->safe()->only(['grade', 'grade_system', 'colour']));

        return $this->show($climb->refresh())->setStatusCode(201);
    }

    public function update(UpdateClimbRequest $request, Climb $climb): JsonResponse
    {
        $climb->fill($request->safe()->only(['grade', 'grade_system', 'colour']));

        if ($request->has('retired')) {
            $climb->retired_at = $request->boolean('retired') ? ($climb->retired_at ?? now()) : null;
        }

        $climb->save();

        return $this->show($climb);
    }
}
