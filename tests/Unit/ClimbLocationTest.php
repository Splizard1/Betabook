<?php

namespace Tests\Unit;

use App\Models\Climb;
use App\Models\Gym;
use PHPUnit\Framework\TestCase;

class ClimbLocationTest extends TestCase
{
    public function test_a_pinned_climb_uses_the_name_of_its_own_level(): void
    {
        $gym = new Gym;
        $gym->wall_layout = ['levels' => [
            ['id' => 1, 'name' => 'Ground floor'],
            ['id' => 2, 'name' => 'Upstairs'],
        ]];
        $climb = new Climb;
        $climb->setRelation('gym', $gym);
        $climb->layout_position = ['level_id' => 2, 'x' => 20, 'y' => 40];

        $this->assertSame(['level' => 'Upstairs'], $climb->layout_location);
    }

    public function test_legacy_pins_default_to_the_ground_floor(): void
    {
        $gym = new Gym;
        $gym->wall_layout = ['walls' => []];
        $climb = new Climb;
        $climb->setRelation('gym', $gym);
        $climb->layout_position = ['x' => 20, 'y' => 40];

        $this->assertSame(['level' => 'Ground floor'], $climb->layout_location);
    }
}
