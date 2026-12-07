<?php

namespace App\Models;

use Database\Factories\UserPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'seed_id', 'title', 'body', 'tags', 'reactions', 'views', 'post_user_id'])]
class UserPost extends Model
{
    /** @use HasFactory<UserPostFactory> */
    use HasFactory;

    /**
     * The number of dummyjson posts every user starts with. Seeded posts
     * expose API ids 1..SNAPSHOT_SIZE; user-added posts continue from
     * SNAPSHOT_SIZE + 1. The database primary key is internal and never
     * exposed through the API.
     */
    public const SNAPSHOT_SIZE = 30;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'views' => 0,
        'post_user_id' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'reactions' => 'array',
            'views' => 'integer',
            'post_user_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Order posts by their API-facing id: the seeded snapshot first
     * (seed_id 1..SNAPSHOT_SIZE), then user-added posts in insertion order.
     *
     * @param  Builder<UserPost>  $query
     * @return Builder<UserPost>
     */
    public function scopeOrderedForApi(Builder $query): Builder
    {
        return $query->orderByRaw('seed_id IS NULL, COALESCE(seed_id, id)');
    }
}
