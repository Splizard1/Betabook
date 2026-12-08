<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListClimbsRequest;
use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

class GymClimbController extends Controller
{
    public function index(ListClimbsRequest $request, Gym $gym): LengthAwarePaginator|JsonResponse
    {
        $climbs = $gym->climbs()
            ->select([...explode(',', Climb::TAG_COLUMNS), 'created_at'])
            ->with('gym:'.Climb::TAG_GYM_COLUMNS)
            ->filtered($request->safe()->except(['gym_id']))
            ->withCount('posts')
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // If the request does not ask for filters, return only the climbs.
        if (! $request->boolean('include_filters')) {
            return $climbs;
        }

        // Return the climbs along with the available filters for the gym.
        return response()->json($climbs->toArray() + [
            'filters' => [
                'grades' => $gym->climbs()->distinct()->orderBy('grade')->pluck('grade'),
                'colours' => $gym->climbs()->whereNotNull('colour')->where('colour', '!=', '')
                    ->distinct()->orderBy('colour')->pluck('colour'),
            ],
        ]);
    }
}
