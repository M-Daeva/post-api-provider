<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserPost;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

class PostSnapshotService
{
    private const SNAPSHOT_SIZE = 30;

    /**
     * Seed the user's private post list with the first 30 dummyjson posts.
     * Does nothing if the user already has posts.
     */
    public function seedFor(User $user): void
    {
        if ($user->posts()->exists()) {
            return;
        }

        $now = now();

        $rows = collect($this->fetchSnapshot())
            ->map(fn (array $post) => [
                'user_id' => $user->id,
                'seed_id' => $post['id'],
                'title' => $post['title'],
                'body' => $post['body'] ?? null,
                'tags' => json_encode($post['tags'] ?? []),
                'reactions' => json_encode($post['reactions'] ?? null),
                'views' => $post['views'] ?? 0,
                'post_user_id' => $post['userId'] ?? 1,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        UserPost::insert($rows);
    }

    /**
     * Fetch the snapshot from dummyjson, falling back to the copy bundled in
     * the repository when the upstream is unreachable.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchSnapshot(): array
    {
        try {
            $response = Http::timeout(10)
                ->get('https://dummyjson.com/posts', [
                    'limit' => self::SNAPSHOT_SIZE,
                    'skip' => 0,
                ]);

            if ($response->successful()) {
                $posts = $response->json('posts');

                if (is_array($posts) && count($posts) === self::SNAPSHOT_SIZE) {
                    return $posts;
                }
            }
        } catch (Throwable) {
            // Fall back to the bundled snapshot below.
        }

        return $this->bundledSnapshot();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bundledSnapshot(): array
    {
        $snapshot = json_decode(
            File::get(database_path('fixtures/dummyjson-posts-1-30.json')),
            true,
        );

        return $snapshot['posts'] ?? [];
    }
}
