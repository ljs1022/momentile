<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_a_case_insensitively_unique_username(): void
    {
        Notification::fake();

        $data = [
            'name' => 'Friend',
            'email' => 'friend@example.com',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
        ];

        $this->postJson('/api/register', $data)->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->postJson('/api/register', $data + ['username' => 'Friend_1'])->assertNoContent(202);
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'username' => 'friend_1']);
        $this->postJson('/api/register', $data + ['username' => 'FRIEND_1'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $data['email'] = 'other@example.com';
        $this->postJson('/api/register', $data + ['username' => 'FRIEND_1'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_existing_account_can_choose_username_and_rename_after_fourteen_days(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('username', null);

        $data = ['username' => 'first_name', 'name' => 'New Name', 'bio' => 'Hello', 'is_private' => true];
        $this->patchJson('/api/profile', $data)->assertOk()->assertJsonPath('username', 'first_name');
        $firstSet = $user->fresh()->username_changed_at;

        $this->travel(13)->days();
        $this->patchJson('/api/profile', array_replace($data, ['username' => 'second_name']))
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->patchJson('/api/profile', array_replace($data, ['is_private' => false]))->assertOk();
        $this->assertTrue($firstSet->equalTo($user->fresh()->username_changed_at));

        $this->travel(1)->days();
        $this->patchJson('/api/profile', array_replace($data, ['username' => 'second_name', 'id' => 999]))
            ->assertOk()->assertJsonPath('id', $user->id);
        $this->getJson('/api/profiles/'.$user->id)->assertOk()->assertJsonPath('username', 'second_name');
    }

    public function test_search_matches_literal_username_prefix_and_only_exposes_public_profile_fields(): void
    {
        $user = User::factory()->create(['username' => 'one_two']);
        User::factory()->create(['username' => 'onextwo']);
        $unverified = User::factory()->unverified()->create(['username' => 'one_hidden']);

        $this->getJson('/api/profiles?q=ONE_')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.is_private', true)
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.username_changed_at');
        $this->getJson('/api/profiles/'.$unverified->id)->assertNotFound();
        $this->patchJson('/api/profile', [])->assertUnauthorized();
    }

    public function test_avatar_can_be_replaced_and_read_from_public_profile(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['username' => 'friend']);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jfZkAAAAASUVORK5CYII=');

        $this->actingAs($user, 'sanctum');
        $this->post('/api/profile/avatar', ['avatar' => UploadedFile::fake()->createWithContent('first.png', $png)])
            ->assertOk()->assertJsonPath('avatar_url', '/api/profiles/'.$user->id.'/avatar');
        $old = $user->fresh()->avatar_path;
        Storage::disk('local')->assertExists($old);

        $this->post('/api/profile/avatar', ['avatar' => UploadedFile::fake()->createWithContent('second.png', $png)])->assertOk();
        Storage::disk('local')->assertMissing($old);
        $this->get('/api/profiles/'.$user->id.'/avatar')->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
