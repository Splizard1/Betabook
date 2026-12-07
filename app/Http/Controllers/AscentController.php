<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAscentRequest;
use App\Http\Requests\UpdateAscentRequest;
use App\Models\Ascent;
use App\Models\Climb;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AscentController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $filters = $request->validate([
            'climb_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $request->user()->ascents()->with([
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
            'climb.gym:id,name,city',
        ]);

        if (isset($filters['climb_id'])) {
            $query->where('climb_id', $filters['climb_id']);
        }

        return $query->orderByDesc('completed_on')->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function show(Ascent $ascent): JsonResponse
    {
        Gate::authorize('view', $ascent);

        return response()->json($ascent->load([
            'climb:id,gym_id,grade,grade_system,colour,retired_at',
            'climb.gym:id,name,city',
        ]));
    }

    public function store(StoreAscentRequest $request, Climb $climb): JsonResponse
    {
        $ascent = new Ascent($request->safe()->only(['completed_on', 'attempts', 'notes', 'sent']));
        $ascent->climb()->associate($climb);
        $request->user()->ascents()->save($ascent);

        return $this->show($ascent->refresh())->setStatusCode(201);
    }

    public function update(UpdateAscentRequest $request, Ascent $ascent): JsonResponse
    {
        $ascent->fill($request->safe()->only(['completed_on', 'attempts', 'notes', 'sent']));

        if ($request->has('climb_id')) {
            $ascent->climb_id = $request->validated('climb_id');
        }

        $ascent->save();

        return $this->show($ascent);
    }

    public function destroy(Ascent $ascent): Response
    {
        Gate::authorize('delete', $ascent);

        $ascent->delete();

        return response()->noContent();
    }
}
