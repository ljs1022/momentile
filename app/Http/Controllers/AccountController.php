<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    private const PASSWORD_FORMAT = 'regex:/\A[^\x00]{1,72}\z/';

    public function register(Request $request): Response
    {
        $request->merge(['username' => is_string($request->username) ? strtolower($request->username) : $request->username]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => [...User::USERNAME_RULES, Rule::unique(User::class)],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8), self::PASSWORD_FORMAT],
        ]);

        try {
            $user = User::createOrFirst(
                ['email' => Str::lower($data['email'])],
                [
                    'name' => $data['name'],
                    'password' => $data['password'],
                    'username' => $data['username'],
                    'username_changed_at' => now(),
                ],
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => '這個帳號名稱已被使用。']);
        }

        if ($user->wasRecentlyCreated) {
            event(new Registered($user));
        }

        return response()->noContent(202);
    }

    public function login(Request $request): array|Response
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', self::PASSWORD_FORMAT],
        ]);

        if (! Auth::guard('web')->attempt([
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
        ])) {
            return response()->noContent(401);
        }

        $request->session()->regenerate();

        return [
            'email_verified' => $request->user()->hasVerifiedEmail(),
            'redirect' => $request->session()->pull('url.intended'),
        ];
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function session(Request $request): array
    {
        return ['email_verified' => $request->user()->hasVerifiedEmail()];
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect('/');
    }

    public function resend(Request $request): Response
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->noContent(202);
    }

    public function forgotPassword(Request $request): Response
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink(['email' => Str::lower($data['email'])]);

        return response()->noContent(202);
    }

    public function resetPassword(Request $request): Response
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8), self::PASSWORD_FORMAT],
        ]);

        $data['email'] = Str::lower($data['email']);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => $password])
                ->setRememberToken(Str::random(60));
            $user->save();

            event(new PasswordReset($user));
        });

        return response()->noContent($status === Password::PasswordReset ? 204 : 422);
    }
}
