<?php

namespace Tests\Feature;

use App\Models\Ascent;
use App\Models\Climb;
use App\Models\Comment;
use App\Models\Gym;
use App\Models\Like;
use App\Models\Post;
use App\Models\Profile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_browse_public_data_but_personal_endpoints_require_login(): void
    {
        $member = User::factory()->create();
        $gym = Gym::factory()->create();
        $climb = Climb::factory()->for($gym)->create();
        $post = Post::factory()->for($member)->for($climb)->create();

        foreach ([
            '/api/gyms',
            '/api/gyms/'.$gym->id,
            '/api/climbs',
            '/api/climbs/'.$climb->id,
            '/api/posts',
            '/api/posts/'.$post->id.'/comments',
            '/api/gyms/'.$gym->id.'/posts',
            '/api/gyms/'.$gym->id.'/climbs',
            '/api/climbs/'.$climb->id.'/posts',
            '/api/users/'.$member->id,
            '/api/users/'.$member->id.'/posts',
        ] as $url) {
            $this->getJson($url)->assertOk();
        }

        $this->getJson('/api/users/'.$member->id)->assertJsonMissingPath('email');
        foreach ([
            '/api/user',
            '/api/feed',
            '/api/ascents',
            '/api/users/'.$member->id.'/follow',
            '/api/gyms/'.$gym->id.'/follow',
        ] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
    }

    public function test_unverified_members_cannot_write_public_content_likes_or_follows(): void
    {
        $member = User::factory()->unverified()->create();
        $otherMember = User::factory()->create();
        $post = Post::factory()->for($member)->create(['body' => 'Original post']);
        $comment = Comment::factory()->for($post)->for($member)->create(['body' => 'Original comment']);
        $gym = Gym::factory()->create();
        Like::factory()->for($member)->for($post)->create();
        $member->following()->attach($otherMember);
        $gym->followers()->attach($member);
        $this->actingAs($member);

        $actions = [
            ['POST', '/api/posts', ['body' => 'Blocked post']],
            ['PATCH', '/api/posts/'.$post->id, ['body' => 'Blocked edit']],
            ['DELETE', '/api/posts/'.$post->id, []],
            ['POST', '/api/posts/'.$post->id.'/comments', ['body' => 'Blocked comment']],
            ['PATCH', '/api/posts/'.$post->id.'/comments/'.$comment->id, ['body' => 'Blocked edit']],
            ['DELETE', '/api/posts/'.$post->id.'/comments/'.$comment->id, []],
            ['POST', '/api/posts/'.$post->id.'/likes', []],
            ['DELETE', '/api/posts/'.$post->id.'/likes', []],
            ['POST', '/api/users/'.$otherMember->id.'/follow', []],
            ['DELETE', '/api/users/'.$otherMember->id.'/follow', []],
            ['POST', '/api/gyms/'.$gym->id.'/follow', []],
            ['DELETE', '/api/gyms/'.$gym->id.'/follow', []],
        ];

        foreach ($actions as [$method, $url, $payload]) {
            $this->json($method, $url, $payload)->assertStatus(409)
                ->assertJsonPath('message', 'Your email address is not verified.');
        }

        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Original post']);
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original comment']);
        $this->assertDatabaseCount('likes', 1);
        $this->assertDatabaseCount('follows', 1);
        $this->assertDatabaseCount('gym_follows', 1);
    }

    public function test_unverified_members_can_set_up_their_account_log_privately_and_confirm_their_email(): void
    {
        Notification::fake();
        $member = User::factory()->unverified()->create();
        $climb = Climb::factory()->create();

        $this->actingAs($member)->patchJson('/api/user', ['name' => 'New Climber'])->assertOk();
        $this->patchJson('/api/profile', ['bio' => 'Setting up my profile'])->assertOk();
        $response = $this->postJson('/api/climbs/'.$climb->id.'/ascents', [
            'completed_on' => '2024-01-01',
        ])->assertCreated();
        $ascentId = $response->json('id');
        $this->getJson('/api/ascents/'.$ascentId)->assertOk();
        $this->patchJson('/api/ascents/'.$ascentId, ['notes' => 'Private note'])->assertOk();
        $this->deleteJson('/api/ascents/'.$ascentId)->assertNoContent();
        $this->postJson('/api/posts', ['body' => 'Not yet verified'])->assertStatus(409);
        $this->postJson('/email/verification-notification')->assertOk();

        Notification::assertSentTo($member, VerifyEmail::class, function (VerifyEmail $notification) use ($member): bool {
            $this->get($notification->toMail($member)->actionUrl)->assertRedirect();

            return true;
        });

        $this->assertTrue($member->fresh()->hasVerifiedEmail());
        $this->postJson('/api/posts', ['body' => 'Now verified'])->assertCreated();
        $this->assertDatabaseHas('profiles', ['user_id' => $member->id, 'bio' => 'Setting up my profile']);
    }

    public function test_verified_members_can_use_social_actions_and_manage_their_own_content(): void
    {
        $member = User::factory()->create();
        $otherMember = User::factory()->create();
        $gym = Gym::factory()->create();

        $post = $this->actingAs($member)->postJson('/api/posts', ['body' => 'My post'])->assertCreated();
        $postId = $post->json('id');
        $comment = $this->postJson('/api/posts/'.$postId.'/comments', ['body' => 'My comment'])->assertCreated();
        $commentId = $comment->json('id');
        $this->patchJson('/api/posts/'.$postId, ['body' => 'Edited post'])->assertOk();
        $this->patchJson('/api/posts/'.$postId.'/comments/'.$commentId, ['body' => 'Edited comment'])->assertOk();
        $this->postJson('/api/posts/'.$postId.'/likes')->assertCreated();
        $this->postJson('/api/users/'.$otherMember->id.'/follow')->assertCreated();
        $this->postJson('/api/gyms/'.$gym->id.'/follow')->assertCreated();
        $this->deleteJson('/api/posts/'.$postId.'/likes')->assertOk();
        $this->deleteJson('/api/users/'.$otherMember->id.'/follow')->assertOk();
        $this->deleteJson('/api/gyms/'.$gym->id.'/follow')->assertOk();
        $this->deleteJson('/api/posts/'.$postId.'/comments/'.$commentId)->assertNoContent();
        $this->deleteJson('/api/posts/'.$postId)->assertNoContent();

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('comments', 0);
        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('follows', 0);
        $this->assertDatabaseCount('gym_follows', 0);
    }

    #[DataProvider('contentPermissions')]
    public function test_roles_have_the_expected_content_and_private_log_permissions(string $roleName, bool $ownsContent, bool $canEdit, bool $canDelete): void
    {
        $member = $this->userWithRole($roleName);
        $owner = $ownsContent ? $member : User::factory()->create();
        $post = Post::factory()->make(['user_id' => $owner->id]);
        $comment = Comment::factory()->make(['user_id' => $owner->id, 'post_id' => 1]);
        $ascent = Ascent::factory()->make([
            'user_id' => $owner->id,
            'climb_id' => 1,
            'completed_on' => '2024-01-01',
        ]);

        $this->assertSame($canEdit, $member->can('update', $post));
        $this->assertSame($canDelete, $member->can('delete', $post));
        $this->assertSame($canEdit, $member->can('update', $comment));
        $this->assertSame($canDelete, $member->can('delete', $comment));
        $this->assertSame($ownsContent, $member->can('view', $ascent));
        $this->assertSame($ownsContent, $member->can('update', $ascent));
        $this->assertSame($ownsContent, $member->can('delete', $ascent));
    }

    public static function contentPermissions(): array
    {
        return [
            'climber owns content' => ['climber', true, true, true],
            'climber owns no content' => ['climber', false, false, false],
            'moderator owns content' => ['moderator', true, true, true],
            'moderator owns no content' => ['moderator', false, false, true],
            'admin owns content' => ['admin', true, true, true],
            'admin owns no content' => ['admin', false, false, true],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_cannot_access_another_members_private_logs_or_edit_their_account(string $roleName): void
    {
        $staff = $this->userWithRole($roleName);
        $member = User::factory()->create();
        Profile::factory()->for($member)->create(['bio' => 'Member bio']);
        $ascent = Ascent::factory()->for($member)->create(['notes' => 'Member private note']);

        $this->actingAs($staff)->getJson('/api/ascents')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/ascents/'.$ascent->id)->assertForbidden()->assertDontSee('Member private note');
        $this->patchJson('/api/ascents/'.$ascent->id, ['notes' => 'Staff edit'])->assertForbidden();
        $this->deleteJson('/api/ascents/'.$ascent->id)->assertForbidden();
        $this->patchJson('/api/user', ['user_id' => $member->id, 'name' => 'Staff own name', 'role_id' => 999999])
            ->assertOk()->assertJsonPath('id', $staff->id);
        $this->patchJson('/api/profile', ['user_id' => $member->id, 'bio' => 'Staff own bio'])
            ->assertOk()->assertJsonPath('id', $staff->id);

        $this->assertDatabaseHas('ascents', ['id' => $ascent->id, 'notes' => 'Member private note']);
        $this->assertDatabaseHas('profiles', ['user_id' => $member->id, 'bio' => 'Member bio']);
        $this->assertDatabaseHas('users', ['id' => $member->id, 'name' => $member->name]);
        $this->assertSame($roleName, $staff->fresh()->role->name);
    }

    public static function staffRoles(): array
    {
        return [
            'moderator' => ['moderator'],
            'admin' => ['admin'],
        ];
    }

    public function test_unverified_staff_cannot_moderate_public_content(): void
    {
        $staff = $this->userWithRole('moderator');
        $staff->email_verified_at = null;
        $staff->save();
        $post = Post::factory()->create();

        $this->actingAs($staff)->deleteJson('/api/posts/'.$post->id)->assertStatus(409);

        $this->assertModelExists($post);
    }

    private function userWithRole(string $name): User
    {
        $role = Role::query()->where('name', $name)->first();

        if ($role === null) {
            $role = new Role;
            $role->name = $name;
            $role->save();
        }

        return User::factory()->for($role)->create();
    }
}
