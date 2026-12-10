<?php

namespace Tests\Feature;

use App\Models\Follow;
use App\Models\User;
use App\Notifications\FollowActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_request_is_idempotent_and_only_the_target_can_approve_it(): void
    {
        $owner = $this->member('owner');
        $follower = $this->member('follower');
        $stranger = $this->member('stranger');

        $this->getJson("/api/profiles/{$owner->id}/followers")->assertForbidden();
        $this->actingAs($follower, 'sanctum');
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertJsonPath('status', Follow::PENDING);
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertJsonPath('status', Follow::PENDING);
        $this->postJson("/api/profiles/{$follower->id}/follow")->assertUnprocessable();
        $this->assertDatabaseCount('follows', 1);
        $this->assertSame(FollowActivity::REQUESTED, $owner->notifications()->sole()->data['event']);
        $this->getJson("/api/profiles/{$owner->id}/followers")->assertForbidden();

        $this->actingAs($stranger, 'sanctum');
        $this->postJson("/api/follow-requests/{$follower->id}/approve")->assertNotFound();
        $this->actingAs($owner, 'sanctum');
        $this->getJson('/api/follow-requests')->assertJsonPath('data.0.id', $follower->id);
        $this->postJson("/api/follow-requests/{$follower->id}/approve")->assertNoContent();
        $this->postJson("/api/follow-requests/{$follower->id}/approve")->assertNoContent();
        $this->assertSame(FollowActivity::ACCEPTED, $follower->notifications()->sole()->data['event']);

        $this->actingAs($follower, 'sanctum');
        $this->getJson("/api/profiles/{$owner->id}")->assertJsonPath('follow_status', Follow::ACCEPTED)
            ->assertJsonPath('can_view_lists', true);
        $this->getJson("/api/profiles/{$owner->id}/followers")->assertOk()->assertJsonPath('data.0.id', $follower->id);
        $this->getJson("/api/profiles/{$owner->id}/following")->assertOk();

        $this->actingAs($owner, 'sanctum');
        $this->deleteJson("/api/followers/{$follower->id}")->assertNoContent();
        $this->actingAs($follower, 'sanctum');
        $this->getJson("/api/profiles/{$owner->id}/followers")->assertForbidden();
    }

    public function test_public_accounts_accept_direct_follows_and_keep_them_when_made_private(): void
    {
        $owner = $this->member('open_owner', private: false);
        $follower = $this->member('follower');

        $this->getJson("/api/profiles/{$owner->id}/following")->assertOk();
        $this->actingAs($follower, 'sanctum');
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertJsonPath('status', Follow::ACCEPTED);
        $this->assertSame(FollowActivity::FOLLOWED, $owner->notifications()->sole()->data['event']);

        $this->actingAs($owner, 'sanctum');
        $this->patchJson('/api/profile', ['username' => $owner->username, 'name' => $owner->name, 'is_private' => true])->assertOk();
        $this->actingAs($follower, 'sanctum');
        $this->getJson("/api/profiles/{$owner->id}/following")->assertOk();
        $this->deleteJson("/api/profiles/{$owner->id}/follow")->assertNoContent();
        $this->getJson("/api/profiles/{$owner->id}/following")->assertForbidden();
    }

    public function test_making_an_account_public_activates_pending_requests_once(): void
    {
        $owner = $this->member('owner');
        $follower = $this->member('follower');
        $this->actingAs($follower, 'sanctum');
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertJsonPath('status', Follow::PENDING);

        $this->actingAs($owner, 'sanctum');
        $data = ['username' => $owner->username, 'name' => $owner->name, 'is_private' => false];
        $this->patchJson('/api/profile', $data)->assertOk();
        $this->patchJson('/api/profile', $data)->assertOk();

        $this->getJson('/api/follow-requests')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('follows', ['follower_id' => $follower->id, 'followed_id' => $owner->id, 'status' => Follow::ACCEPTED]);
        $this->assertSame(FollowActivity::ACCOUNT_PUBLIC, $follower->notifications()->sole()->data['event']);
    }

    public function test_pending_requests_can_be_withdrawn_or_rejected(): void
    {
        $owner = $this->member('owner');
        $follower = $this->member('follower');
        $this->actingAs($follower, 'sanctum');
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertOk();
        $this->deleteJson("/api/profiles/{$owner->id}/follow")->assertNoContent();
        $this->assertDatabaseCount('follows', 0);
        $this->postJson("/api/profiles/{$owner->id}/follow")->assertOk();

        $this->actingAs($owner, 'sanctum');
        $this->deleteJson("/api/follow-requests/{$follower->id}")->assertNoContent();
        $this->assertDatabaseCount('follows', 0);
        $this->assertSame(0, $follower->notifications()->count());
    }

    public function test_notifications_are_scoped_and_can_be_marked_read_individually_and_together(): void
    {
        $owner = $this->member('owner');
        $actor = $this->member('actor');
        $owner->notify(new FollowActivity(FollowActivity::REQUESTED, $actor));
        $owner->notify(new FollowActivity(FollowActivity::REQUESTED, $actor));
        $notification = $owner->notifications()->firstOrFail();

        $this->actingAs($actor, 'sanctum');
        $this->patchJson("/api/notifications/{$notification->id}/read")->assertNotFound();
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 0);

        $this->actingAs($owner, 'sanctum');
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 2);
        $this->patchJson("/api/notifications/{$notification->id}/read")->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 1);
        $this->patchJson('/api/notifications/read-all')->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread_count', 0);
    }

    private function member(string $username, bool $private = true): User
    {
        return User::factory()->create(['username' => $username, 'is_private' => $private]);
    }
}
