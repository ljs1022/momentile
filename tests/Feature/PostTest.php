<?php

namespace Tests\Feature;

use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PostTest extends TestCase
{
    use RefreshDatabase;

    public function test_publication_requires_text_or_photos_and_caps_count_at_ten(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['username' => 'author']);
        $this->actingAs($author, 'sanctum');

        $this->postJson('/api/posts', ['body' => '   ', 'photos' => []])->assertUnprocessable();
        $this->post('/api/posts', ['photos' => array_map(fn ($i) => $this->photo("$i.png"), range(1, 11))], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertDatabaseCount('posts', 0);

        $this->postJson('/api/posts', ['body' => 'Only text'])->assertCreated()->assertJsonCount(0, 'photos');
        $response = $this->post('/api/posts', ['photos' => array_map(fn ($i) => $this->photo("$i.png"), range(1, 10))]);
        $response->assertCreated()->assertJsonPath('body', null)->assertJsonCount(10, 'photos');
        $post = Post::findOrFail($response->json('id'));
        $this->assertSame(range(0, 9), $post->photos->pluck('position')->all());
        Storage::disk('local')->assertExists($post->photos->pluck('path')->all());
    }

    public function test_only_the_author_can_edit_and_delete_a_post(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['username' => 'author', 'is_private' => false]);
        $other = User::factory()->create(['username' => 'other']);
        $this->actingAs($author, 'sanctum');
        $post = $this->post('/api/posts', ['body' => 'Original', 'photos' => [$this->photo('one.png')]])->assertCreated()->json();
        $path = Post::findOrFail($post['id'])->photos()->firstOrFail()->path;

        $this->actingAs($other, 'sanctum');
        $this->patchJson('/api/posts/'.$post['id'], ['body' => 'Changed'])->assertForbidden();
        $this->deleteJson('/api/posts/'.$post['id'])->assertForbidden();

        $this->actingAs($author, 'sanctum');
        $this->patchJson('/api/posts/'.$post['id'], ['body' => null, 'photos' => []])
            ->assertOk()->assertJsonPath('body', null)->assertJsonCount(1, 'photos');
        $text = $this->postJson('/api/posts', ['body' => 'Only text'])->assertCreated()->json('id');
        $this->patchJson('/api/posts/'.$text, ['body' => ' '])->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->deleteJson('/api/posts/'.$post['id'])->assertNoContent();
        Storage::disk('local')->assertMissing($path);
        $this->getJson('/api/posts/'.$post['id'])->assertNotFound();
    }

    public function test_a_failed_photo_write_cleans_up_and_leaves_no_post(): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->twice()->andReturn('posts/first.png', false);
        $disk->shouldReceive('delete')->once()->with(['posts/first.png'])->andReturnTrue();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $author = User::factory()->create(['username' => 'author']);
        $this->actingAs($author, 'sanctum');
        $this->post('/api/posts', ['photos' => [$this->photo('one.png'), $this->photo('two.png')]])
            ->assertServiceUnavailable();
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('post_photos', 0);
    }

    public function test_public_images_become_private_immediately_and_require_an_accepted_follow(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['username' => 'author', 'is_private' => false]);
        $follower = User::factory()->create(['username' => 'follower']);
        $this->actingAs($author, 'sanctum');
        $post = $this->post('/api/posts', ['photos' => [$this->photo('photo.png')]])->assertCreated()->json();
        $otherPost = $this->postJson('/api/posts', ['body' => 'Other'])->assertCreated()->json();
        $url = $post['photos'][0]['url'];

        Auth::forgetGuards();
        $this->getJson('/api/posts/'.$post['id'])->assertOk();
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/posts/'.$otherPost['id'].'/photos/'.$post['photos'][0]['id'])->assertNotFound();

        $author->forceFill(['is_private' => true])->save();
        $this->getJson('/api/posts/'.$post['id'])->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->actingAs($follower, 'web');
        $this->get($url)->assertNotFound();
        $follow = $author->incomingFollows()->create(['follower_id' => $follower->id, 'status' => Follow::PENDING]);
        $this->get($url)->assertNotFound();
        $follow->update(['status' => Follow::ACCEPTED]);
        $this->get($url)->assertOk();
        $follow->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_feed_only_contains_own_and_accepted_follows_and_uses_stable_cursor(): void
    {
        $viewer = User::factory()->create(['username' => 'viewer']);
        $followed = User::factory()->create(['username' => 'followed']);
        $pending = User::factory()->create(['username' => 'pending']);
        $public = User::factory()->create(['username' => 'open_account', 'is_private' => false]);
        $viewer->outgoingFollows()->create(['followed_id' => $followed->id, 'status' => Follow::ACCEPTED]);
        $viewer->outgoingFollows()->create(['followed_id' => $pending->id, 'status' => Follow::PENDING]);
        $this->freezeSecond();

        $ids = [];
        for ($i = 0; $i < 16; $i++) {
            $ids[] = Post::create(['user_id' => $i % 2 ? $viewer->id : $followed->id, 'body' => 'Feed'])->id;
        }
        Post::create(['user_id' => $pending->id, 'body' => 'Pending']);
        Post::create(['user_id' => $public->id, 'body' => 'Public but not followed']);

        $this->actingAs($viewer, 'sanctum');
        $page = $this->getJson('/api/feed')->assertOk()->assertJsonCount(15, 'data')->json();
        $this->assertSame(array_slice(array_reverse($ids), 0, 15), array_column($page['data'], 'id'));
        Post::create(['user_id' => $viewer->id, 'body' => 'New post after first page']);
        $this->getJson('/api/feed?cursor='.urlencode($page['next_cursor']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids[0]);
    }

    private function photo(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jfZkAAAAASUVORK5CYII=',
        ));
    }
}
