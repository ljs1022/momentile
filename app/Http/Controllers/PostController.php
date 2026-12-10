<?php

namespace App\Http\Controllers;

use App\Models\Follow;
use App\Models\Post;
use App\Models\PostPhoto;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PostController extends Controller
{
    public function feed(Request $request): array
    {
        $viewer = $request->user();
        $followed = $viewer->outgoingFollows()->where('status', Follow::ACCEPTED)->select('followed_id');

        $page = Post::whereHas('author', fn ($query) => $query->whereNotNull('email_verified_at')->whereNotNull('username'))
            ->where(fn ($query) => $query->where('user_id', $viewer->id)->orWhereIn('user_id', $followed))
            ->with(['author', 'photos'])
            ->withCount(['likes', 'activeComments as comments_count'])
            ->withExists(['likes as liked' => fn ($query) => $query->where('user_id', $viewer->id)])
            ->latest('created_at')->latest('id')
            ->cursorPaginate(15);

        return $this->page($page, $viewer);
    }

    public function profile(Request $request, User $user): array
    {
        $viewer = $request->user('sanctum');
        abort_unless($user->isDiscoverable() && $user->canViewRestrictedProfile($viewer), 404);

        $page = Post::where('user_id', $user->id)->with(['author', 'photos'])->latest('created_at')->latest('id')
            ->cursorPaginate(15);

        return $this->page($page, $viewer);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        $viewer = $request->user('sanctum');
        abort_unless($post->canBeViewedBy($viewer), 404);

        return response()->json($this->present($post->loadMissing('photos'), $viewer))
            ->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $request, Post $post, PostPhoto $photo): StreamedResponse
    {
        abort_unless($post->canBeViewedBy($request->user('sanctum')), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $author = $request->user();
        abort_unless($author->isDiscoverable(), 403, '請先設定帳號名稱。');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:photos'],
            'photos' => ['nullable', 'array', 'list', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $disk = Storage::disk('local');
        $paths = [];

        try {
            foreach ($data['photos'] ?? [] as $photo) {
                $path = $photo->store('posts', 'local');
                abort_if($path === false, 503, '照片儲存失敗，請稍後重試。');
                $paths[] = $path;
            }

            $post = DB::transaction(function () use ($author, $data, $paths): Post {
                $post = Post::create(['user_id' => $author->id, 'body' => $data['body'] ?? null]);

                foreach ($paths as $position => $path) {
                    $post->photos()->create(['path' => $path, 'position' => $position]);
                }

                return $post;
            });
        } catch (Throwable $exception) {
            $disk->delete($paths);

            throw $exception;
        }

        return response()->json($this->present($post->load(['author', 'photos']), $author), 201);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        $this->requireAuthor($request, $post);
        $data = $request->validate(['body' => ['present', 'nullable', 'string', 'max:5000']]);

        if ($data['body'] === null && ! $post->photos()->exists()) {
            throw ValidationException::withMessages(['body' => '貼文至少要有一張照片或非空白文字。']);
        }

        $post->update($data);

        return response()->json($this->present($post->load(['author', 'photos']), $request->user()));
    }

    public function destroy(Request $request, Post $post): Response
    {
        $this->requireAuthor($request, $post);

        $paths = DB::transaction(function () use ($post): array {
            $paths = $post->photos()->pluck('path')->all();
            $post->delete();

            return $paths;
        });

        Storage::disk('local')->delete($paths);

        return response()->noContent();
    }

    private function requireAuthor(Request $request, Post $post): void
    {
        abort_unless($request->user()->id === $post->user_id, 403);
    }

    private function page(CursorPaginator $page, ?User $viewer): array
    {
        return [
            'data' => $page->getCollection()->map(fn (Post $post) => $this->present($post, $viewer)),
            'next_cursor' => $page->nextCursor()?->encode(),
        ];
    }

    private function present(Post $post, ?User $viewer): array
    {
        $summary = [
            'id' => $post->id,
            'author' => $post->author->profileSummary(),
            'body' => $post->body,
            'published_at' => $post->created_at->toIso8601String(),
            'can_edit' => $viewer?->id === $post->user_id,
            'photos' => $post->photos->map(fn (PostPhoto $photo) => [
                'id' => $photo->id,
                'url' => route('posts.photo', [$post, $photo], absolute: false),
            ]),
        ];

        if (array_key_exists('likes_count', $post->getAttributes())) {
            $summary['likes_count'] = $post->likes_count;
            $summary['comments_count'] = $post->comments_count;
            $summary['liked'] = $post->liked;
            $summary['can_like'] = $viewer?->isDiscoverable() ?? false;
        }

        return $summary;
    }
}
