<?php

namespace App\Http\Controllers;

use App\Models\Follow;
use App\Models\User;
use App\Notifications\FollowActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class FollowController extends Controller
{
    public function followers(Request $request, User $user): LengthAwarePaginator
    {
        abort_unless($user->isDiscoverable(), 404);
        abort_unless($user->canViewRestrictedProfile($request->user('sanctum')), 403);

        return $this->members($user->incomingFollows()->where('status', Follow::ACCEPTED)->with('follower')->latest('id')->paginate(20), 'follower');
    }

    public function following(Request $request, User $user): LengthAwarePaginator
    {
        abort_unless($user->isDiscoverable(), 404);
        abort_unless($user->canViewRestrictedProfile($request->user('sanctum')), 403);

        return $this->members($user->outgoingFollows()->where('status', Follow::ACCEPTED)->with('followed')->latest('id')->paginate(20), 'followed');
    }

    public function requests(Request $request): LengthAwarePaginator
    {
        return $this->members($request->user()->incomingFollows()->where('status', Follow::PENDING)->with('follower')->latest('id')->paginate(20), 'follower');
    }

    public function store(Request $request, User $user): array
    {
        $actor = $request->user();
        abort_unless($actor->isDiscoverable(), 403);
        abort_if($actor->is($user), 422, '無法追蹤自己的帳號。');

        return DB::transaction(function () use ($actor, $user): array {
            $target = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($target->isDiscoverable(), 404);

            $follow = $target->incomingFollows()->firstOrCreate(
                ['follower_id' => $actor->id],
                ['status' => $target->is_private ? Follow::PENDING : Follow::ACCEPTED],
            );

            if ($follow->wasRecentlyCreated) {
                $event = $follow->status === Follow::PENDING ? FollowActivity::REQUESTED : FollowActivity::FOLLOWED;
                $target->notify(new FollowActivity($event, $actor));
            }

            return ['status' => $follow->status];
        });
    }

    public function destroy(Request $request, User $user): Response
    {
        $this->removeFollow($user, $request->user());

        return response()->noContent();
    }

    public function approve(Request $request, User $user): Response
    {
        DB::transaction(function () use ($request, $user): void {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            $follow = $owner->incomingFollows()->where('follower_id', $user->id)->firstOrFail();

            if ($follow->status === Follow::PENDING) {
                $follow->update(['status' => Follow::ACCEPTED]);
                $user->notify(new FollowActivity(FollowActivity::ACCEPTED, $owner));
            }
        });

        return response()->noContent();
    }

    public function reject(Request $request, User $user): Response
    {
        $this->removeFollow($request->user(), $user, Follow::PENDING);

        return response()->noContent();
    }

    public function removeFollower(Request $request, User $user): Response
    {
        $this->removeFollow($request->user(), $user, Follow::ACCEPTED);

        return response()->noContent();
    }

    private function removeFollow(User $owner, User $follower, ?string $status = null): void
    {
        DB::transaction(function () use ($owner, $follower, $status): void {
            $lockedOwner = User::lockForUpdate()->findOrFail($owner->id);
            $lockedOwner->incomingFollows()->where('follower_id', $follower->id)
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->delete();
        });
    }

    private function members(LengthAwarePaginator $page, string $relation): LengthAwarePaginator
    {
        return $page->through(fn (Follow $follow) => $follow->{$relation}->profileSummary());
    }
}
