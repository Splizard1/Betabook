<?php

namespace App\Http\Controllers;

use App\Models\Climb;
use App\Models\Gym;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GymLayoutController extends Controller
{
    private const POINT = ['required', 'integer', 'between:0,100'];

    public function show(Gym $gym): JsonResponse
    {
        $levels = $this->levels($gym);

        return response()->json([
            'walls' => $levels[0]['walls'],
            'levels' => $levels,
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
            'level_id' => ['sometimes', 'required', 'integer', 'min:1'],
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

            $levels = $this->levels($gym);
            $index = $this->levelIndex($levels, (int) ($data['level_id'] ?? 1));
            $walls = array_map(fn(array $wall): array => array_map('intval', $wall), $data['walls']);
            $levels[$index]['walls'] = $walls;

            return ['walls' => $walls, ...$this->saveLevels($gym, $levels)];
        }, 3);

        return response()->json($layout);
    }

    public function addLevel(Request $request, Gym $gym): JsonResponse
    {
        Gate::authorize('update', $gym);

        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $layout = DB::transaction(function () use ($gym, $data): array {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);
            $levels = $this->levels($gym);

            foreach ($levels as $level) {
                if (Str::lower($level['name']) === Str::lower($data['name'])) {
                    throw ValidationException::withMessages(['name' => 'A level with this name already exists.']);
                }
            }

            $id = max(array_column($levels, 'id')) + 1;
            $levels[] = ['id' => $id, 'name' => $data['name'], 'walls' => []];

            return ['level_id' => $id, ...$this->saveLevels($gym, $levels)];
        }, 3);

        return response()->json($layout, 201);
    }

    public function pin(Request $request, Gym $gym, int $climb): JsonResponse
    {
        Gate::authorize('update', $gym);

        $data = $request->validate([
            'position' => ['present', 'nullable', 'array:x,y,level_id', 'required_array_keys:x,y'],
            'position.x' => ['required_with:position', 'integer', 'between:0,100'],
            'position.y' => ['required_with:position', 'integer', 'between:0,100'],
            'position.level_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        $climb = DB::transaction(function () use ($gym, $climb, $data): Climb {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);

            $climb = $gym->climbs()->whereNull('retired_at')->lockForUpdate()->findOrFail($climb);
            $position = $data['position'];

            if ($position !== null) {
                $this->levelIndex($this->levels($gym), (int) ($position['level_id'] ?? 1));
                $position = array_map('intval', $position);
            }

            $climb->layout_position = $position;
            $climb->save();

            return $climb;
        }, 3);

        return response()->json($climb->only(['id', 'grade', 'colour', 'layout_position']));
    }

    private function levels(Gym $gym): array
    {
        // Return the levels from the gym's wall layout, or a default level if none exist.
        return $gym->wall_layout['levels'] ?? [
            [
                'id' => 1,
                'name' => 'Ground floor',
                'walls' => $gym->wall_layout['walls'] ?? [],
            ]
        ];
    }

    private function levelIndex(array $levels, int $id): int
    {
        $index = array_search($id, array_column($levels, 'id'), true);
        abort_if($index === false, 404, 'This layout level no longer exists.');

        return $index;
    }

    private function saveLevels(Gym $gym, array $levels): array
    {
        $gym->wall_layout = [
            'revision' => ($gym->wall_layout['revision'] ?? 0) + 1,
            'levels' => $levels,
        ];
        $gym->save();

        return $gym->wall_layout;
    }
}
