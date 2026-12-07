<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mirrors the dummyjson post object shape exactly so clients can swap
 * providers without changes.
 *
 * The `api_id` attribute is computed by the controller: seeded posts expose
 * their snapshot id (1..30), user-added posts continue from 31. The database
 * primary key is internal and must never be exposed.
 *
 * @property array<int, string>|null $tags
 * @property int $post_user_id
 * @property int $api_id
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
            'id' => $this->api_id,
            'title' => $this->title,
            'body' => $this->body,
            'tags' => $this->tags ?? [],
            'reactions' => $this->reactions ?: (object) [],
            'views' => $this->views,
            'userId' => $this->post_user_id,
        ];
    }
}
