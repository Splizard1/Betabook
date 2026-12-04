<?php

namespace Tests\Feature;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\Gym;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AscentTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_can_record_a_completion_with_attempts_date_and_notes(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $gym = Gym::factory()->create(['name' => 'Beta Works']);
        $climb = Climb::factory()->for($gym)->create(['grade' => 'V4']);
        $otherClimb = Climb::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/climbs/'.$climb->id.'/ascents', [
            'completed_on' => '2024-01-15',
            'attempts' => 3,
            'notes' => 'A heel hook helped with the last move.',
            'user_id' => $otherUser->id,
            'climb_id' => $otherClimb->id,
        ])->assertCreated()->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('climb_id', $climb->id)->assertJsonPath('completed_on', '2024-01-15')
            ->assertJsonPath('attempts', 3)->assertJsonPath('climb.grade', 'V4')
            ->assertJsonPath('climb.gym.name', 'Beta Works');

        $this->assertDatabaseHas('ascents', [
            'id' => $response->json('id'),
            'user_id' => $user->id,
            'climb_id' => $climb->id,
            'attempts' => 3,
            'notes' => 'A heel hook helped with the last move.',
        ]);
        $this->assertSame('2024-01-15', $user->ascents()->sole()->completed_on->toDateString());
        $this->getJson('/api/climbs/'.$climb->id)->assertOk()->assertJsonPath('ascents_count', 1);
    }

    public function test_members_can_log_multiple_completions_of_a_retired_climb_with_optional_fields_omitted(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create(['retired_at' => now()]);

        foreach (['2024-01-15', '2024-02-15'] as $date) {
            $this->actingAs($user)->postJson('/api/climbs/'.$climb->id.'/ascents', [
                'completed_on' => $date,
            ])->assertCreated()->assertJsonPath('attempts', null)->assertJsonPath('notes', null);
        }

        $this->assertDatabaseCount('ascents', 2);
        $this->getJson('/api/ascents?climb_id='.$climb->id)->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.completed_on', '2024-02-15');
    }

    public function test_the_log_list_is_private_filtered_paginated_and_ordered_by_completion_date(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $climb = Climb::factory()->create();
        $ascents = Ascent::factory()->count(21)->for($user)->for($climb)->create([
            'completed_on' => '2024-01-01',
            'notes' => 'My climbing log',
        ]);
        $ascents->first()->update(['completed_on' => '2024-02-01']);
        Ascent::factory()->for($user)->create(['notes' => 'My other climb']);
        Ascent::factory()->for($otherUser)->for($climb)->create(['notes' => 'Another member private note']);

        $this->actingAs($user)->getJson('/api/ascents?user_id='.$otherUser->id)->assertOk()
            ->assertJsonPath('total', 22)->assertDontSee('Another member private note');
        $response = $this->getJson('/api/ascents?climb_id='.$climb->id)->assertOk()
            ->assertJsonCount(20, 'data')->assertJsonPath('total', 21)
            ->assertJsonPath('data.0.id', $ascents->first()->id)->assertDontSee('My other climb');

        $this->assertStringContainsString('climb_id='.$climb->id, $response->json('next_page_url'));
        $this->getJson('/api/ascents?climb_id='.$climb->id.'&page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_members_can_read_their_own_record_including_legacy_unknown_dates(): void
    {
        $user = User::factory()->create();
        $ascent = Ascent::factory()->for($user)->create(['completed_on' => null, 'notes' => 'An older log']);

        $this->actingAs($user)->getJson('/api/ascents/'.$ascent->id)
            ->assertOk()->assertJsonPath('notes', 'An older log')->assertJsonPath('completed_on', null)
            ->assertJsonPath('climb.id', $ascent->climb_id)->assertJsonMissingPath('user.email');
    }

    public function test_members_can_correct_their_record_and_climb_without_changing_ownership(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ascent = Ascent::factory()->for($user)->create();
        $replacement = Climb::factory()->create();

        $this->actingAs($user)->patchJson('/api/ascents/'.$ascent->id, [
            'climb_id' => (string) $replacement->id,
            'completed_on' => '2024-02-02',
            'attempts' => 5,
            'notes' => 'Corrected my climbing log.',
            'user_id' => $otherUser->id,
            'id' => 999999,
        ])->assertOk()->assertJsonPath('id', $ascent->id)->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('climb_id', $replacement->id)->assertJsonPath('climb.id', $replacement->id)
            ->assertJsonPath('completed_on', '2024-02-02')->assertJsonPath('attempts', 5);

        $this->assertDatabaseHas('ascents', [
            'id' => $ascent->id,
            'user_id' => $user->id,
            'climb_id' => $replacement->id,
            'notes' => 'Corrected my climbing log.',
        ]);
    }

    public function test_partial_updates_preserve_omitted_fields_and_optional_fields_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $ascent = Ascent::factory()->for($user)->create(['completed_on' => '2024-01-01', 'attempts' => 3]);

        $this->actingAs($user)->patchJson('/api/ascents/'.$ascent->id, ['notes' => 'Updated note'])
            ->assertOk()->assertJsonPath('attempts', 3)->assertJsonPath('completed_on', '2024-01-01');
        $this->patchJson('/api/ascents/'.$ascent->id, ['notes' => null, 'attempts' => null])
            ->assertOk()->assertJsonPath('notes', null)->assertJsonPath('attempts', null);

        $this->assertDatabaseHas('ascents', ['id' => $ascent->id, 'notes' => null, 'attempts' => null]);
        $this->assertSame('2024-01-01', $ascent->fresh()->completed_on->toDateString());
    }

    public function test_deleting_a_record_preserves_other_records_and_the_climb(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $ascent = Ascent::factory()->for($user)->for($climb)->create();
        $otherAscent = Ascent::factory()->for($climb)->create();

        $this->actingAs($user)->deleteJson('/api/ascents/'.$ascent->id)->assertNoContent();

        $this->assertModelMissing($ascent);
        $this->assertModelExists($otherAscent);
        $this->assertModelExists($climb);
        $this->getJson('/api/ascents/'.$ascent->id)->assertNotFound();
        $this->getJson('/api/climbs/'.$climb->id)->assertOk()->assertJsonPath('ascents_count', 1);
    }

    public function test_other_members_cannot_read_edit_or_delete_a_private_record_and_receive_403(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $ascent = Ascent::factory()->for($owner)->create(['notes' => 'Private climbing note', 'attempts' => 3]);

        $this->actingAs($otherUser)->getJson('/api/ascents/'.$ascent->id)
            ->assertForbidden()->assertDontSee('Private climbing note');
        $this->patchJson('/api/ascents/'.$ascent->id, ['attempts' => 9, 'user_id' => $otherUser->id])
            ->assertForbidden();
        $this->deleteJson('/api/ascents/'.$ascent->id)->assertForbidden();

        $this->assertDatabaseHas('ascents', ['id' => $ascent->id, 'user_id' => $owner->id, 'attempts' => 3]);
    }

    public function test_logging_a_completion_requires_a_date(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();

        $this->actingAs($user)->postJson('/api/climbs/'.$climb->id.'/ascents', [
            'attempts' => 2,
        ])->assertUnprocessable()->assertJsonValidationErrors('completed_on');

        $this->assertDatabaseCount('ascents', 0);
    }

    #[DataProvider('invalidLogFields')]
    public function test_invalid_log_fields_are_rejected_on_create_and_update_with_422(string $field, mixed $value): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $ascent = Ascent::factory()->for($user)->for($climb)->create([
            'completed_on' => '2024-01-01',
            'attempts' => 3,
            'notes' => 'Original note',
        ]);
        $payload = array_merge(['completed_on' => '2024-02-01'], [$field => $value]);

        $this->actingAs($user)->postJson('/api/climbs/'.$climb->id.'/ascents', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->patchJson('/api/ascents/'.$ascent->id, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('ascents', 1);
        $this->assertDatabaseHas('ascents', ['id' => $ascent->id, 'attempts' => 3, 'notes' => 'Original note']);
        $this->assertSame('2024-01-01', $ascent->fresh()->completed_on->toDateString());
    }

    public static function invalidLogFields(): array
    {
        return [
            'invalid date' => ['completed_on', '2024-02-31'],
            'future date' => ['completed_on', '2099-01-01'],
            'cleared completion date' => ['completed_on', null],
            'zero attempts' => ['attempts', 0],
            'fractional attempts' => ['attempts', 1.5],
            'out of range attempts' => ['attempts', 4294967296],
            'long notes' => ['notes', str_repeat('a', 5001)],
        ];
    }

    public function test_a_record_cannot_be_moved_to_a_missing_climb(): void
    {
        $user = User::factory()->create();
        $ascent = Ascent::factory()->for($user)->create();

        $this->actingAs($user)->patchJson('/api/ascents/'.$ascent->id, [
            'climb_id' => 999999,
            'notes' => 'Must not be saved',
        ])->assertUnprocessable()->assertJsonValidationErrors('climb_id');

        $this->assertDatabaseHas('ascents', ['id' => $ascent->id, 'climb_id' => $ascent->climb_id, 'notes' => $ascent->notes]);
    }

    public function test_malformed_log_filters_and_missing_records_are_handled(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson('/api/ascents?climb_id=invalid')->assertUnprocessable()->assertJsonValidationErrors('climb_id');
        $this->getJson('/api/ascents/999999')->assertNotFound();
        $this->patchJson('/api/ascents/999999', ['notes' => 'Missing'])->assertNotFound();
        $this->deleteJson('/api/ascents/999999')->assertNotFound();
        $this->postJson('/api/climbs/999999/ascents', ['completed_on' => '2024-01-01'])->assertNotFound();
    }

    public function test_guests_cannot_use_the_log_endpoints_and_receive_401(): void
    {
        $ascent = Ascent::factory()->create();

        $this->getJson('/api/ascents')->assertUnauthorized();
        $this->getJson('/api/ascents/'.$ascent->id)->assertUnauthorized();
        $this->postJson('/api/climbs/'.$ascent->climb_id.'/ascents', ['completed_on' => '2024-01-01'])->assertUnauthorized();
        $this->patchJson('/api/ascents/'.$ascent->id, ['notes' => 'Anonymous'])->assertUnauthorized();
        $this->deleteJson('/api/ascents/'.$ascent->id)->assertUnauthorized();

        $this->assertDatabaseCount('ascents', 1);
        $this->assertModelExists($ascent);
    }
}
