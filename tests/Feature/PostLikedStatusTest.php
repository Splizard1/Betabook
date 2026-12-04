<?php

namespace Tests\Feature;

use App\Models\Climb;
use App\Models\Gym;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PostLikedStatusTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('postLists')]
    public function test_post_lists_show_the_viewers_likes_without_confusing_them_with_other_members_likes(string $path): void
    {
        $viewer = User::factory()->unverified()->create();
        $author = User::factory()->create();
        $gym = Gym::factory()->create();
        $climb = Climb::factory()->for($gym)->create();
        $viewer->following()->attach($author);
        $otherMembersPost = Post::factory()->for($author)->for($climb)->create();
        $likedPost = Post::factory()->for($author)->for($climb)->create();
        Like::factory()->for($otherMembersPost)->for($author)->create();
        Like::factory()->for($likedPost)->for($viewer)->create();
        $url = strtr($path, [
            '{user}' => (string) $author->id,
            '{gym}' => (string) $gym->id,
            '{climb}' => (string) $climb->id,
        ]);

        $this->actingAs($viewer)->getJson($url)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $likedPost->id)
            ->assertJsonPath('data.0.liked_by_me', true)
            ->assertJsonPath('data.0.likes_count', 1)
            ->assertJsonPath('data.1.id', $otherMembersPost->id)
            ->assertJsonPath('data.1.liked_by_me', false)
            ->assertJsonPath('data.1.likes_count', 1);
    }

    public static function postLists(): array
    {
        return [
            'all posts' => ['/api/posts'],
            'following feed' => ['/api/feed'],
            'member posts' => ['/api/users/{user}/posts'],
            'gym posts' => ['/api/gyms/{gym}/posts'],
            'climb posts' => ['/api/climbs/{climb}/posts'],
        ];
    }

    public function test_guests_see_false_on_public_post_lists_and_individual_posts_even_when_others_have_liked_them(): void
    {
        $author = User::factory()->create();
        $climb = Climb::factory()->create();
        $post = Post::factory()->for($author)->for($climb)->create();
        Like::factory()->for($post)->for($author)->create();

        foreach ([
            '/api/posts',
            '/api/users/'.$author->id.'/posts',
            '/api/gyms/'.$climb->gym_id.'/posts',
            '/api/climbs/'.$climb->id.'/posts',
        ] as $url) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.0.liked_by_me', false)
                ->assertJsonPath('data.0.likes_count', 1);
        }

        $this->getJson('/api/posts/'.$post->id)->assertOk()
            ->assertJsonPath('liked_by_me', false)
            ->assertJsonPath('likes_count', 1);
    }

    public function test_a_posts_author_and_supplied_user_id_do_not_determine_the_viewers_liked_status(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $post = Post::factory()->for($author)->create();
        Like::factory()->for($post)->for($author)->create();

        $this->actingAs($viewer)->getJson('/api/posts/'.$post->id.'?user_id='.$author->id)
            ->assertOk()
            ->assertJsonPath('liked_by_me', false)
            ->assertJsonPath('likes_count', 1);
    }

    public function test_sanctum_token_authentication_also_identifies_the_viewer_on_public_post_reads(): void
    {
        $viewer = User::factory()->create();
        $post = Post::factory()->create();
        Like::factory()->for($post)->for($viewer)->create();
        $token = $viewer->createToken('post-status-test')->plainTextToken;

        $this->withToken($token)->getJson('/api/posts')
            ->assertOk()->assertJsonPath('data.0.liked_by_me', true);
        $this->getJson('/api/posts/'.$post->id)
            ->assertOk()->assertJsonPath('liked_by_me', true);
    }

    public function test_creating_editing_liking_and_unliking_a_post_return_the_current_liked_status(): void
    {
        $viewer = User::factory()->create();
        $otherMember = User::factory()->create();
        $response = $this->actingAs($viewer)->postJson('/api/posts', ['body' => 'My climbing update.'])
            ->assertCreated()->assertJsonPath('liked_by_me', false);
        $post = Post::findOrFail($response->json('id'));
        Like::factory()->for($post)->for($otherMember)->create();

        $this->postJson('/api/posts/'.$post->id.'/likes')->assertCreated();
        $this->patchJson('/api/posts/'.$post->id, ['body' => 'Updated climbing beta.'])
            ->assertOk()
            ->assertJsonPath('liked_by_me', true)
            ->assertJsonPath('likes_count', 2);
        $this->getJson('/api/posts/'.$post->id)
            ->assertOk()->assertJsonPath('liked_by_me', true);

        $this->deleteJson('/api/posts/'.$post->id.'/likes')
            ->assertOk()->assertJsonPath('liked', false)->assertJsonPath('likes_count', 1);
        $this->getJson('/api/posts/'.$post->id)
            ->assertOk()->assertJsonPath('liked_by_me', false)->assertJsonPath('likes_count', 1);
        $this->assertDatabaseMissing('likes', ['post_id' => $post->id, 'user_id' => $viewer->id]);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $otherMember->id]);
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Updated climbing beta.']);
    }
}
