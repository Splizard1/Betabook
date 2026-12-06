<?php

namespace App\Http\Controllers;

use App\Models\Gym;
use App\Services\PostcodeLookup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Controller for finding gyms near a given postcode.
class NearbyGymController extends Controller
{
    private const RADIUS_MILES = 100;

    public function __invoke(Request $request, PostcodeLookup $postcodes): JsonResponse
    {
        $validated = $request->validate(['postcode' => ['required', 'string', 'max:20']]);
        $origin = $postcodes->lookup($validated['postcode']);

        // Haversine formula used calculate straight line distance on a sphere
        $distance = '3958.76 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(latitude - ?) / 2), 2)'
            . ' + COS(RADIANS(?)) * COS(RADIANS(latitude)) * POWER(SIN(RADIANS(longitude - ?) / 2), 2)))';
        $coordinates = [$origin['latitude'], $origin['latitude'], $origin['longitude']];

        // Query gyms within the specified radius, calculating distance and ordering by it.
        $gyms = Gym::query()
            ->select(['id', 'name', 'city', 'address', 'postcode'])
            ->selectRaw($distance . ' as distance_miles', $coordinates)
            ->withCount(['climbs as active_climbs_count' => fn(Builder $climbs): Builder => $climbs->whereNull('retired_at')])
            ->whereNotNull(['latitude', 'longitude'])
            ->whereRaw($distance . ' <= ?', [...$coordinates, self::RADIUS_MILES])
            ->orderBy('distance_miles')->orderBy('name')->orderBy('id')
            ->paginate(20)->withQueryString();

        return response()->json($gyms->toArray() + ['radius_miles' => self::RADIUS_MILES]);
    }
}
