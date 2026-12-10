<?php

namespace App\Http\Controllers;

use App\Models\Follow;
use App\Models\User;
use App\Notifications\FollowActivity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController extends Controller
{
    public function search(Request $request): array
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:30', 'regex:/\A[a-zA-Z0-9_]+\z/']]);
        $prefix = str_replace('_', '!_', strtolower($data['q']));

        return User::whereNotNull('email_verified_at')
            ->whereRaw("username LIKE ? ESCAPE '!'", [$prefix.'%'])
            ->orderBy('username')
            ->paginate(20, ['id', 'username', 'name', 'bio', 'is_private', 'avatar_path'])
            ->withQueryString()
            ->through(fn (User $user) => $user->profileSummary())
            ->toArray();
    }

    public function show(Request $request, User $user): array
    {
        abort_unless($user->isDiscoverable(), 404);
        $viewer = $request->user('sanctum');
        $canFollow = $viewer?->isDiscoverable() && $viewer->isNot($user);

        return $user->profileSummary() + [
            'can_follow' => $canFollow,
            'can_view_lists' => $user->canViewRestrictedProfile($viewer),
            'can_manage_followers' => $viewer?->is($user) && $viewer->hasVerifiedEmail(),
            'follow_status' => $canFollow
                ? $user->incomingFollows()->where('follower_id', $viewer->id)->value('status')
                : null,
        ];
    }

    public function avatar(User $user): StreamedResponse
    {
        abort_unless($user->isDiscoverable() && $user->avatar_path, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($user->avatar_path), 404);

        return $disk->response($user->avatar_path, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function own(Request $request): array
    {
        return $this->ownProfile($request->user());
    }

    public function update(Request $request): array
    {
        $request->merge(['username' => is_string($request->username) ? strtolower($request->username) : $request->username]);
        $data = $request->validate([
            'username' => User::USERNAME_RULES,
            'name' => ['required', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:160'],
            'is_private' => ['required', 'boolean'],
        ]);

        try {
            $user = DB::transaction(function () use ($request, $data): User {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);

                if ($user->username !== $data['username']) {
                    $next = $user->username_changed_at?->addDays(14);
                    if ($next?->isFuture()) {
                        throw ValidationException::withMessages(['username' => '下次可修改時間：'.$next->toIso8601String()]);
                    }

                    $user->username_changed_at = now();
                }

                $wentPublic = $user->is_private && ! $data['is_private'];
                $user->forceFill($data)->save();

                if ($wentPublic) {
                    $user->incomingFollows()->where('status', Follow::PENDING)->with('follower')
                        ->eachById(function (Follow $follow) use ($user): void {
                            $follow->update(['status' => Follow::ACCEPTED]);
                            $follow->follower->notify(new FollowActivity(FollowActivity::ACCOUNT_PUBLIC, $user));
                        });
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => '這個帳號名稱已被使用。']);
        }

        return $this->ownProfile($user);
    }

    public function updateAvatar(Request $request): array
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        abort_unless($request->user()->username !== null, 422, '請先設定帳號名稱。');

        $disk = Storage::disk('local');
        $path = $request->file('avatar')->store('avatars', 'local');
        abort_if($path === false, 503, '頭像儲存失敗，請稍後再試。');

        try {
            [$user, $oldPath] = DB::transaction(function () use ($request, $path): array {
                $user = User::lockForUpdate()->findOrFail($request->user()->id);
                $oldPath = $user->avatar_path;
                $user->forceFill(['avatar_path' => $path])->save();

                return [$user, $oldPath];
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($oldPath !== null) {
            $disk->delete($oldPath);
        }

        return $this->ownProfile($user);
    }

    private function ownProfile(User $user): array
    {
        return $user->profileSummary() + [
            'next_username_change_at' => $user->username_changed_at?->addDays(14)->toIso8601String(),
        ];
    }
}
