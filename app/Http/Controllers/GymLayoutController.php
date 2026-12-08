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
        $layout = $this->layoutPayload($gym);

        return response()->json([
            'walls' => $layout['levels'][0]['walls'],
            ...$layout,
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
            'walls.*' => ['required', 'array:x1,y1,x2,y2,name'],
            'walls.*.x1' => self::POINT,
            'walls.*.y1' => self::POINT,
            'walls.*.x2' => self::POINT,
            'walls.*.y2' => self::POINT,
            'walls.*.name' => ['nullable', 'string', 'max:60'],
            'labels' => ['sometimes', 'array', 'list', 'max:100'],
            'labels.*' => ['required', 'array:text,x,y'],
            'labels.*.text' => ['required', 'string', 'max:60'],
            'labels.*.x' => self::POINT,
            'labels.*.y' => self::POINT,
        ]);

        $layout = DB::transaction(function () use ($gym, $data): array {
            $gym = Gym::query()->lockForUpdate()->findOrFail($gym->id);
            Gate::authorize('update', $gym);
            $revision = $gym->wall_layout['revision'] ?? 0;

            // An older draft must not overwrite a layout saved by another editor.
            abort_if($revision !== (int) $data['revision'], 409, 'The layout changed while you were editing.');

            $levels = $gym->layoutLevels();
            $index = $this->levelIndex($levels, (int) ($data['level_id'] ?? 1));
            $walls = array_map($this->normaliseWall(...), $data['walls']);
            if (isset($data['labels'])) {
                $levels[$index]['labels'] = array_map(fn (array $label): array => [
                    'text' => trim($label['text']),
                    'x' => (int) $label['x'],
                    'y' => (int) $label['y'],
                ], $data['labels']);
            } else {
                $levels[$index]['labels'] = $this->levelLabels($levels[$index]);
            }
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
            $levels = $gym->layoutLevels();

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
                $this->levelIndex($gym->layoutLevels(), (int) ($position['level_id'] ?? 1));
                $position = array_map('intval', $position);
            }

            $climb->layout_position = $position;
            $climb->save();

            return $climb;
        }, 3);

        return response()->json($climb->only(['id', 'grade', 'colour', 'layout_position']));
    }

    private function normaliseWall(array $wall): array
    {
        $name = trim($wall['name'] ?? '');
        unset($wall['name']);

        $wall = array_map('intval', $wall);
        if ($name !== '') {
            $wall['name'] = $name;
        }

        return $wall;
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

        return $this->layoutPayload($gym);
    }

    private function layoutPayload(Gym $gym): array
    {
        return [
            'revision' => $gym->wall_layout['revision'] ?? 0,
            'levels' => array_map(fn (array $level): array => [
                'id' => $level['id'],
                'name' => $level['name'],
                'walls' => $level['walls'],
                'labels' => $this->levelLabels($level),
            ], $gym->layoutLevels()),
        ];
    }

    private function levelLabels(array $level): array
    {
        if (isset($level['labels'])) {
            return $level['labels'];
        }

        // Start existing wall names at their old positions so they can be moved independently.
        $labels = [];
        foreach ($level['walls'] as $wall) {
            if (($wall['name'] ?? '') !== '') {
                $labels[] = [
                    'text' => $wall['name'],
                    'x' => (int) round(($wall['x1'] + $wall['x2']) / 2),
                    'y' => (int) round(($wall['y1'] + $wall['y2']) / 2),
                ];
            }
        }

        return $labels;
    }
}
