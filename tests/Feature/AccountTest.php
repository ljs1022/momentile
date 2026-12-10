<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_private_unverified_account_and_sends_email(): void
    {
        Notification::fake();

        $this->postJson('/api/register', $this->registration())->assertNoContent(202);

        $user = User::where('email', 'friend@example.com')->sole();
        $this->assertTrue($user->is_private);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('test-password', $user->password));
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertGuest();
    }

    public function test_duplicate_registration_has_the_same_response_and_preserves_the_account(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'friend@example.com']);
        $original = $user->password;

        $this->postJson('/api/register', $this->registration(['email' => 'FRIEND@example.com']))
            ->assertNoContent(202);

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($original, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    public function test_unverified_account_can_sign_in_and_resend_but_cannot_use_verified_api(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('email_verified', false);
        $this->getJson('/api/session')->assertJsonPath('email_verified', false);
        $this->getJson('/api/account', ['Origin' => config('app.url')])->assertForbidden();
        $this->postJson('/api/email/verification-notification')->assertNoContent(202);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_verification_link_continues_after_sign_in(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->verificationLink($user);

        $this->get($link)->assertRedirect(route('login'));
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertJsonPath('redirect', $link);
        $this->get($link)->assertRedirect('/');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->getJson('/api/account', ['Origin' => config('app.url')])->assertOk();
    }

    public function test_expired_or_other_users_links_cannot_verify_an_account(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationLink($user, expired: true))->assertForbidden();
        $this->get($this->verificationLink($other))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_password_reset_uses_an_email_link_and_keeps_the_account_unverified(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/forgot-password', ['email' => 'unknown@example.com'])->assertNoContent(202);
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertNoContent(202);
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->get(route('password.reset', $notification->token))->assertOk();

        $data = [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ];
        $this->postJson('/api/reset-password', $data)->assertNoContent();
        $this->postJson('/api/reset-password', $data)->assertUnprocessable();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_password_reset_invalidates_an_existing_session(): void
    {
        $user = User::factory()->unverified()->create();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNoContent();

        Auth::forgetGuards();

        $this->getJson('/api/session')->assertUnauthorized();
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Friend',
            'username' => 'friend',
            'email' => 'friend@example.com',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
        ], $overrides);
    }

    private function verificationLink(User $user, bool $expired = false): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            $expired ? now()->subMinute() : now()->addHour(),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );
    }
}
