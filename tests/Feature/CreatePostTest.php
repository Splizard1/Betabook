<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatePostTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_user_can_create_a_post_and_see_it_in_the_feed(): void
    {
        $user = User::factory()->create(['name' => 'Maya Climber']);

        $response = $this->actingAs($user)->postJson('/api/posts', [
            'body' => 'Finally sent that V5!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('body', 'Finally sent that V5!')
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', 'Maya Climber')
            ->assertJsonPath('likes_count', 0)
            ->assertJsonPath('comments_count', 0)
            ->assertJsonPath('climb_id', null)
            ->assertJsonPath('climb', null)
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('posts', [
            'id' => $response->json('id'),
            'user_id' => $user->id,
            'body' => 'Finally sent that V5!',
        ]);

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $response->json('id'))
            ->assertJsonPath('data.0.user.name', 'Maya Climber');
    }

    public function test_guests_cannot_create_posts(): void
    {
        $this->postJson('/api/posts', [
            'body' => 'Finally sent that V5!',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_users_cannot_create_posts_as_someone_else(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/posts', [
            'body' => 'My climbing update.',
            'user_id' => $otherUser->id,
        ]);

        $response->assertCreated()->assertJsonPath('user_id', $user->id);

        $this->assertDatabaseHas('posts', [
            'id' => $response->json('id'),
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('posts', ['user_id' => $otherUser->id]);
    }

    public function test_invalid_post_text_is_rejected_without_saving_any_posts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach ([
            [],
            ['body' => null],
            ['body' => ''],
            ['body' => '   '],
            ['body' => 123],
            ['body' => ['invalid']],
            ['body' => str_repeat('a', 5001)],
        ] as $payload) {
            $this->postJson('/api/posts', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('body');
        }

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_a_post_can_contain_up_to_five_thousand_characters(): void
    {
        $user = User::factory()->create();
        $body = str_repeat('a', 5000);

        $this->actingAs($user)->postJson('/api/posts', ['body' => $body])
            ->assertCreated()
            ->assertJsonPath('body', $body);

        $this->assertDatabaseHas('posts', ['user_id' => $user->id, 'body' => $body]);
    }
}
