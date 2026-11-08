<?php

namespace Tests\Feature;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Gym;
use App\Models\Like;
use App\Models\Post;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_and_profile_are_connected_in_both_directions(): void
    {
        $user = User::factory()->create();
        $profile = Profile::factory()->for($user)->create();

        $this->assertTrue($user->profile->is($profile));
        $this->assertTrue($profile->user->is($user));
    }

    public function test_posts_and_comments_resolve_their_correct_authors(): void
    {
        $author = User::factory()->create();
        $commenter = User::factory()->create();
        $post = Post::factory()->for($author)->create();
        $comment = Comment::factory()->for($commenter)->for($post)->create();

        $this->assertTrue($author->posts->contains($post));
        $this->assertTrue($post->user->is($author));
        $this->assertTrue($post->comments->contains($comment));
        $this->assertTrue($commenter->comments->contains($comment));
        $this->assertTrue($comment->user->is($commenter));
        $this->assertTrue($comment->post->is($post));
    }

    public function test_a_gym_has_climbs_and_each_climb_belongs_to_its_gym(): void
    {
        $gym = Gym::factory()->create();
        $climb = Climb::factory()->for($gym)->create();

        $this->assertTrue($gym->climbs->contains($climb));
        $this->assertTrue($climb->gym->is($gym));
    }

    public function test_likes_connect_users_and_posts_in_both_directions(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();
        $like = Like::factory()->for($user)->for($post)->create();

        $this->assertTrue($user->likes->contains($like));
        $this->assertTrue($post->likes->contains($like));
        $this->assertTrue($like->user->is($user));
        $this->assertTrue($like->post->is($post));
        $this->assertSame([$post->id], $user->likedPosts->modelKeys());
        $this->assertSame([$user->id], $post->likedBy->modelKeys());
        $this->assertNotNull($user->likedPosts->first()->pivot->created_at);
    }

    public function test_followers_and_following_preserve_the_direction_of_a_follow(): void
    {
        [$sam, $frodo, $gimli] = User::factory()->count(3)->create()->all();
        $follow = Follow::factory()->for($sam, 'follower')->for($frodo, 'followed')->create();
        Follow::factory()->for($frodo, 'follower')->for($gimli, 'followed')->create();

        $this->assertSame([$frodo->id], $sam->following->modelKeys());
        $this->assertCount(0, $sam->followers);
        $this->assertSame([$sam->id], $frodo->followers->modelKeys());
        $this->assertSame([$gimli->id], $frodo->following->modelKeys());
        $this->assertTrue($follow->follower->is($sam));
        $this->assertTrue($follow->followed->is($frodo));
    }

    public function test_repeat_ascents_keep_their_individual_dates_and_pivot_details(): void
    {
        $user = User::factory()->create();
        $climb = Climb::factory()->create();
        $first = Ascent::factory()->for($user)->for($climb)->create([
            'completed_on' => today()->subDays(2),
            'attempts' => 4,
            'notes' => 'First completion.',
        ]);
        $repeat = Ascent::factory()->for($user)->for($climb)->create([
            'completed_on' => today()->subDay(),
            'attempts' => 1,
            'notes' => 'A smoother repeat.',
        ]);

        $completed = $user->completedClimbs()->orderByPivot('completed_on')->get();

        $this->assertCount(2, $user->ascents);
        $this->assertCount(2, $climb->ascents);
        $this->assertCount(2, $climb->climbers);
        $this->assertSame([$climb->id, $climb->id], $completed->modelKeys());
        $this->assertSame([$first->id, $repeat->id], $completed->pluck('pivot.id')->all());
        $this->assertSame(4, $completed->first()->pivot->attempts);
        $this->assertSame('A smoother repeat.', $completed->last()->pivot->notes);
        $this->assertTrue($first->user->is($user));
        $this->assertTrue($first->climb->is($climb));
    }
}
