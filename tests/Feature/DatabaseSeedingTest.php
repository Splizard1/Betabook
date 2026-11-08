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
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FollowSeeder;
use Database\Seeders\LikeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_seeders_run_on_a_fresh_database_and_create_connected_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach ([Role::class, User::class, Profile::class, Post::class, Comment::class, Gym::class, Climb::class, Ascent::class, Like::class, Follow::class] as $model) {
            $this->assertGreaterThan(0, $model::count(), $model.' has no seeded records.');
        }

        $this->assertSame(User::count(), Profile::count());
        $this->assertDatabaseCount('roles', 3);
        $this->assertSame(0, User::doesntHave('role')->count());
        $this->assertSame(0, User::doesntHave('profile')->count());
        $this->assertSame(0, Follow::whereColumn('follower_id', 'followed_id')->count());
        $this->assertSame(0, Post::doesntHave('user')->count());
        $this->assertSame(0, Comment::doesntHave('user')->orDoesntHave('post')->count());
        $this->assertSame(0, Climb::doesntHave('gym')->count());
        $this->assertSame(0, Ascent::doesntHave('user')->orDoesntHave('climb')->count());
        $this->assertSame(0, Like::doesntHave('user')->orDoesntHave('post')->count());
        $this->assertSame(0, Follow::doesntHave('follower')->orDoesntHave('followed')->count());

        $frodo = User::where('email', 'frodo@example.com')->firstOrFail();
        $sam = User::where('email', 'sam@example.com')->firstOrFail();

        $this->assertTrue($sam->following->contains($frodo));
        $this->assertTrue($frodo->followers->contains($sam));
        $this->assertGreaterThanOrEqual(3, $frodo->ascents()->count());
        $this->assertSame('V3', $frodo->profile->climbing_grade);
        $this->assertSame('climber', $frodo->role->name);
        $this->assertSame('admin', User::where('email', 'aragorn@example.com')->firstOrFail()->role->name);
        $this->assertSame('moderator', User::where('email', 'legolas@example.com')->firstOrFail()->role->name);
    }

    public function test_like_and_follow_seeders_handle_a_small_exhausted_pool_without_duplicates(): void
    {
        [$first, $second] = User::factory()->count(2)->create()->all();
        $post = Post::factory()->for($first)->create();
        Like::factory()->for($first)->for($post)->create();
        Follow::factory()->for($first, 'follower')->for($second, 'followed')->create();

        $this->seed([LikeSeeder::class, FollowSeeder::class]);
        $this->seed([LikeSeeder::class, FollowSeeder::class]);

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseCount('likes', 2);
        $this->assertDatabaseCount('follows', 2);
        $this->assertSame(0, Follow::whereColumn('follower_id', 'followed_id')->count());
    }

    public function test_factories_work_independently_and_generate_climbing_data_with_plausible_dates(): void
    {
        $post = Post::factory()->create();
        $comment = Comment::factory()->create();
        $profile = Profile::factory()->create([
            'climbing_since' => today()->subWeek(),
        ]);
        $ascent = Ascent::factory()->for($profile->user)->create();

        $this->assertInstanceOf(User::class, $post->user);
        $this->assertInstanceOf(User::class, $comment->user);
        $this->assertInstanceOf(Post::class, $comment->post);
        $this->assertInstanceOf(Gym::class, $ascent->climb->gym);
        $this->assertMatchesRegularExpression('/^V[0-8]$/', $ascent->climb->grade);
        $this->assertSame('V-scale', $ascent->climb->grade_system);
        $this->assertGreaterThanOrEqual(1, $ascent->attempts);
        $this->assertLessThanOrEqual(10, $ascent->attempts);
        $this->assertTrue($ascent->completed_on->greaterThanOrEqualTo($profile->climbing_since));
        $this->assertTrue($ascent->completed_on->lessThanOrEqualTo(today()));
        $this->assertStringNotContainsString('Lorem ipsum', $post->body);
        $this->assertStringNotContainsString('Lorem ipsum', $comment->body);
    }
}
