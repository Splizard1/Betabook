<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use DatabaseMigrations;

    #[DataProvider('staffRoles')]
    public function test_staff_can_remove_public_content_but_cannot_rewrite_it_or_ignore_comment_scope(string $roleName): void
    {
        Storage::fake('public');
        $role = new Role;
        $role->name = $roleName;
        $role->save();
        $staff = User::factory()->for($role)->create();
        $post = Post::factory()->create(['body' => 'Original post']);
        $comment = Comment::factory()->for($post)->create(['body' => 'Original comment']);
        $otherPost = Post::factory()->create();
        $mediaPath = 'posts/'.$post->id.'/beta.jpg';
        $otherMediaPath = 'posts/'.$otherPost->id.'/keep.jpg';
        Storage::disk('public')->put($mediaPath, 'Post photo');
        Storage::disk('public')->put($otherMediaPath, 'Other post photo');

        $this->actingAs($staff)->patchJson('/api/posts/'.$post->id, ['body' => 'Staff rewrite'])->assertForbidden();
        $this->patchJson('/api/posts/'.$post->id.'/comments/'.$comment->id, ['body' => 'Staff rewrite'])->assertForbidden();
        $this->deleteJson('/api/posts/'.$otherPost->id.'/comments/'.$comment->id)->assertNotFound();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Original post']);
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original comment']);

        $this->deleteJson('/api/posts/'.$post->id.'/comments/'.$comment->id)->assertNoContent();

        $this->assertModelMissing($comment);
        $this->assertModelExists($post);
        $this->deleteJson('/api/posts/'.$post->id)->assertNoContent();

        $this->assertModelMissing($post);
        $this->assertModelExists($otherPost);
        Storage::disk('public')->assertMissing($mediaPath);
        Storage::disk('public')->assertExists($otherMediaPath);
    }

    public static function staffRoles(): array
    {
        return [
            'moderator' => ['moderator'],
            'admin' => ['admin'],
        ];
    }
}
