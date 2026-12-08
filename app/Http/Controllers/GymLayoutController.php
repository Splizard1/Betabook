<?php

namespace App\Http\Controllers;

use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GymLayoutController extends Controller
{
    private const POINT = ['required', 'integer', 'between:0,100'];

    public function show(Gym $gym): JsonResponse
    {
        return response()->json([
            'walls' => $gym->wall_layout['walls'] ?? [],
            'revision' => $gym->wall_layout['revision'] ?? 0,
            'pins' => $gym->climbs()
                ->whereNull('retired_at')
                ->whereNotNull('layout_position')
                ->orderBy('id')
                ->get(['id', 'grade', 'colour', 'layout_position']),
        ]);
    }

    public function update(Request $request, Gym $gym): JsonResponse
    {
        Gate::authorize('update', $gym);

        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'walls' => ['present', 'array', 'list', 'max:100'],
            'walls.*' => ['required', 'array:x1,y1,x2,y2'],
            'walls.*.x1' => self::POINT,
            'walls.*.y1' => self::POINT,
            'walls.*.x2' => self::POINT,
            'walls.*.y2' => self::POINT,
        ]);

        $layout = DB::transaction(function () use ($gym, $data): array {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);
            $revision = $gym->wall_layout['revision'] ?? 0;

            // An older draft must not overwrite a layout saved by another editor.
            abort_if($revision !== (int) $data['revision'], 409, 'The walls changed while you were editing.');

            $gym->wall_layout = [
                'revision' => $revision + 1,
                'walls' => array_map(fn (array $wall): array => array_map('intval', $wall), $data['walls']),
            ];
            $gym->save();

            return $gym->wall_layout;
        }, 3);

        return response()->json($layout);
    }

    public function pin(Request $request, Gym $gym, int $climb): JsonResponse
    {
        Gate::authorize('update', $gym);

        $data = $request->validate([
            'position' => ['present', 'nullable', 'array:x,y', 'required_array_keys:x,y'],
            'position.x' => ['required_with:position', 'integer', 'between:0,100'],
            'position.y' => ['required_with:position', 'integer', 'between:0,100'],
        ]);

        $climb = DB::transaction(function () use ($gym, $climb, $data): Climb {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);

            $climb = $gym->climbs()->whereNull('retired_at')->lockForUpdate()->findOrFail($climb);
            $climb->layout_position = $data['position'] === null ? null : array_map('intval', $data['position']);
            $climb->save();

            return $climb;
        }, 3);

        return response()->json($climb->only(['id', 'grade', 'colour', 'layout_position']));
    }
}
