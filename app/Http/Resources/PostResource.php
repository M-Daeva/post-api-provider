<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mirrors the dummyjson post object shape exactly so clients can swap
 * providers without changes.
 *
 * @property array<int, string>|null $tags
 * @property int $post_user_id
 */
class PostResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'tags' => $this->tags ?? [],
            'reactions' => $this->reactions ?: (object) [],
            'views' => $this->views,
            'userId' => $this->post_user_id,
        ];
    }
}
