<?php

namespace Tests\Feature;

use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PostActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostInteractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_likes_are_unique_and_create_one_notification(): void
    {
        $owner = $this->member('owner');
        $actor = $this->member('actor');
        $post = Post::create(['user_id' => $owner->id, 'body' => 'Post']);
        $actor->outgoingFollows()->create(['followed_id' => $owner->id, 'status' => Follow::ACCEPTED]);
        $this->actingAs($actor, 'sanctum');

        $this->putJson("/api/posts/{$post->id}/like")->assertOk()->assertJsonPath('count', 1)->assertJsonPath('liked', true);
        $this->putJson("/api/posts/{$post->id}/like")->assertOk()->assertJsonPath('count', 1);
        $this->getJson('/api/feed')->assertOk()
            ->assertJsonPath('data.0.likes_count', 1)
            ->assertJsonPath('data.0.comments_count', 0)
            ->assertJsonPath('data.0.liked', true)
            ->assertJsonPath('data.0.can_like', true);
        $this->assertSame(PostActivity::LIKED, $owner->notifications()->sole()->data['event']);
        $this->deleteJson("/api/posts/{$post->id}/like")->assertOk()->assertJsonPath('count', 0)->assertJsonPath('liked', false);
    }

    public function test_replies_keep_one_level_and_deleting_the_root_preserves_them(): void
    {
        $owner = $this->member('owner');
        $reader = $this->member('reader');
        $other = $this->member('other');
        $this->freezeSecond();
        $post = Post::create(['user_id' => $owner->id, 'body' => 'Post']);
        $path = "/api/posts/{$post->id}/comments";

        $this->actingAs($reader, 'sanctum');
        $root = $this->postJson($path, ['body' => 'Root'])->assertCreated()
            ->assertJsonPath('created_at', now()->toIso8601String())->json('id');
        $this->assertSame(PostActivity::COMMENTED, $owner->notifications()->sole()->data['event']);

        $this->actingAs($owner, 'sanctum');
        $reply = $this->postJson($path, ['body' => 'Reply', 'reply_to_id' => $root])->assertCreated()
            ->assertJsonPath('created_at', now()->toIso8601String())->json('id');
        $this->assertSame(PostActivity::REPLIED, $reader->notifications()->sole()->data['event']);

        $this->actingAs($other, 'sanctum');
        $this->postJson($path, ['body' => 'Reply to reply', 'reply_to_id' => $reply])
            ->assertCreated()->assertJsonPath('thread_id', $root)->assertJsonPath('reply_to', 'owner');
        $this->getJson($path)->assertJsonPath('comments_count', 3);
        $this->deleteJson("$path/$root")->assertForbidden();
        $otherPost = Post::create(['user_id' => $other->id, 'body' => 'Different post']);
        $this->postJson("/api/posts/{$otherPost->id}/comments", ['body' => 'Wrong post', 'reply_to_id' => $root])->assertNotFound();
        $this->getJson("/api/posts/{$otherPost->id}/comments/$root/replies")->assertNotFound();

        $this->actingAs($owner, 'sanctum');
        $this->deleteJson("$path/$root")->assertNoContent();
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.body', null)->assertJsonPath('data.0.author', null)
            ->assertJsonPath('comments_count', 2);
        $this->getJson('/api/feed')->assertJsonPath('data.0.comments_count', 2);
        $this->getJson("$path/$root/replies")->assertOk()->assertJsonCount(2, 'data');

        $this->deleteJson("/api/posts/{$post->id}")->assertNoContent();
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_private_post_interactions_use_current_viewing_permissions(): void
    {
        $owner = $this->member('owner', private: true);
        $reader = $this->member('reader');
        $post = Post::create(['user_id' => $owner->id, 'body' => 'Private']);
        $prefix = "/api/posts/{$post->id}";

        $this->getJson("$prefix/comments")->assertNotFound();
        $this->actingAs($reader, 'sanctum');
        $this->postJson("$prefix/comments", ['body' => 'No access'])->assertNotFound();
        $this->putJson("$prefix/like")->assertNotFound();

        $follow = $owner->incomingFollows()->create(['follower_id' => $reader->id, 'status' => Follow::ACCEPTED]);
        $this->postJson("$prefix/comments", ['body' => 'Has access'])->assertCreated();
        $this->putJson("$prefix/like")->assertOk();
        $follow->delete();
        $this->getJson("$prefix/likes")->assertNotFound();
        $this->getJson("$prefix/comments")->assertNotFound();
    }

    private function member(string $name, bool $private = false): User
    {
        return User::factory()->create(['username' => $name, 'is_private' => $private]);
    }
}
