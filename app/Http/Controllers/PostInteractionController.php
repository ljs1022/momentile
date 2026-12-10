<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PostActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PostInteractionController extends Controller
{
    public function likes(Request $request, Post $post): array
    {
        $viewer = $request->user('sanctum');
        abort_unless($post->canBeViewedBy($viewer), 404);

        return $this->likeSummary($post, $viewer);
    }

    public function like(Request $request, Post $post): array
    {
        $actor = $request->user();
        abort_unless($actor->isDiscoverable(), 403);
        abort_unless($post->canBeViewedBy($actor), 404);

        DB::transaction(function () use ($post, $actor): void {
            $like = $post->likes()->createOrFirst(['user_id' => $actor->id]);

            if ($like->wasRecentlyCreated && $actor->id !== $post->user_id) {
                $post->author->notify(new PostActivity(PostActivity::LIKED, $actor, $post));
            }
        });

        return $this->likeSummary($post, $actor);
    }

    public function unlike(Request $request, Post $post): array
    {
        $actor = $request->user();
        abort_unless($post->canBeViewedBy($actor), 404);
        $post->likes()->where('user_id', $actor->id)->delete();

        return $this->likeSummary($post, $actor);
    }

    public function comments(Request $request, Post $post): array
    {
        $viewer = $request->user('sanctum');
        abort_unless($post->canBeViewedBy($viewer), 404);

        $page = $post->comments()->whereNull('thread_id')->with('author')->oldest('id')->paginate(20)
            ->through(fn (Comment $comment) => $this->present($comment, $post, $viewer));

        return $page->toArray() + ['comments_count' => $post->activeComments()->count()];
    }

    public function replies(Request $request, Post $post, Comment $comment): LengthAwarePaginator
    {
        $viewer = $request->user('sanctum');
        abort_unless($post->canBeViewedBy($viewer) && $comment->thread_id === null, 404);

        return $post->comments()->where('thread_id', $comment->id)->with(['author', 'replyTo.author'])->oldest('id')->paginate(20)
            ->through(fn (Comment $reply) => $this->present($reply, $post, $viewer));
    }

    public function comment(Request $request, Post $post): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isDiscoverable(), 403);
        abort_unless($post->canBeViewedBy($actor), 404);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'reply_to_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $comment = DB::transaction(function () use ($post, $actor, $data): Comment {
            $lockedPost = Post::lockForUpdate()->findOrFail($post->id);
            $target = isset($data['reply_to_id'])
                ? $lockedPost->comments()->whereNotNull('body')->findOrFail($data['reply_to_id'])
                : null;

            $comment = $lockedPost->comments()->create([
                'user_id' => $actor->id,
                'body' => $data['body'],
                'thread_id' => $target?->thread_id ?? $target?->id,
                'reply_to_id' => $target?->id,
            ]);

            if ($target && $target->user_id !== $actor->id) {
                $target->author->notify(new PostActivity(PostActivity::REPLIED, $actor, $post));
            }

            if ($post->user_id !== $actor->id && $post->user_id !== $target?->user_id) {
                $post->author->notify(new PostActivity(PostActivity::COMMENTED, $actor, $post));
            }

            return $comment;
        });

        return response()->json($this->present($comment->load(['author', 'replyTo.author']), $post, $actor), 201);
    }

    public function removeComment(Request $request, Post $post, Comment $comment): Response
    {
        $actor = $request->user();
        abort_unless($actor->id === $comment->user_id || $actor->id === $post->user_id, 403);

        DB::transaction(function () use ($post, $comment): void {
            $lockedPost = Post::lockForUpdate()->findOrFail($post->id);
            $current = $lockedPost->comments()->findOrFail($comment->id);

            if ($current->thread_id === null && $lockedPost->comments()->where('thread_id', $current->id)->exists()) {
                $current->update(['body' => null]);
            } else {
                $thread = $current->thread_id;
                $current->delete();

                if ($thread !== null && ! $lockedPost->comments()->where('thread_id', $thread)->exists()) {
                    $lockedPost->comments()->whereNull('body')->whereKey($thread)->delete();
                }
            }
        });

        return response()->noContent();
    }

    private function likeSummary(Post $post, ?User $viewer): array
    {
        return [
            'count' => $post->likes()->count(),
            'liked' => $viewer !== null && $post->likes()->where('user_id', $viewer->id)->exists(),
            'can_interact' => $viewer?->isDiscoverable() ?? false,
        ];
    }

    private function present(Comment $comment, Post $post, ?User $viewer): array
    {
        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'thread_id' => $comment->thread_id,
            'created_at' => $comment->created_at->toIso8601String(),
            'author' => $comment->body === null ? null : $comment->author->profileSummary(),
            'reply_to' => $comment->replyTo?->body === null ? null : $comment->replyTo->author->username,
            'can_delete' => $comment->body !== null && $viewer?->hasVerifiedEmail()
                && ($viewer->id === $comment->user_id || $viewer->id === $post->user_id),
        ];
    }
}
