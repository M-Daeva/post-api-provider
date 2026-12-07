<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AddPostRequest;
use App\Http\Resources\PostResource;
use App\Models\User;
use App\Models\UserPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'Posts API',
    version: '1.0',
    description: 'Private posts API. Authenticate with the X-API-Key header (get a key from the dashboard). Each key owns a private copy of the posts dataset.',
)]
#[OA\SecurityScheme(
    securityScheme: 'ApiKeyAuth',
    type: 'apiKey',
    in: 'header',
    name: 'X-API-Key',
)]
#[OA\Tag(name: 'Posts', description: 'Private posts endpoints')]
#[OA\Schema(
    schema: 'Post',
    required: ['id', 'title', 'body', 'tags', 'reactions', 'views', 'userId'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'title', type: 'string', example: 'His mother had always taught him'),
        new OA\Property(property: 'body', type: 'string', example: 'His mother had always taught him...'),
        new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string'), example: ['history', 'american']),
        new OA\Property(property: 'reactions', type: 'object', example: ['likes' => 192, 'dislikes' => 25]),
        new OA\Property(property: 'views', type: 'integer', example: 305),
        new OA\Property(property: 'userId', type: 'integer', example: 121),
    ],
)]
#[OA\Schema(
    schema: 'PostList',
    required: ['posts', 'total', 'skip', 'limit'],
    properties: [
        new OA\Property(property: 'posts', type: 'array', items: new OA\Items(ref: '#/components/schemas/Post')),
        new OA\Property(property: 'total', type: 'integer', example: 30),
        new OA\Property(property: 'skip', type: 'integer', example: 0),
        new OA\Property(property: 'limit', type: 'integer', example: 30),
    ],
)]
#[OA\Schema(
    schema: 'Error',
    required: ['message'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Unauthorized'),
    ],
)]
class PostController extends Controller
{
    /**
     * List the authenticated user's posts.
     */
    #[OA\Get(
        path: '/api/posts',
        summary: 'List posts',
        description: 'Returns the authenticated user\'s private posts with pagination.',
        tags: ['Posts'],
        security: [['ApiKeyAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', schema: new OA\Schema(type: 'integer', default: 30, maximum: 100, minimum: 1)),
            new OA\Parameter(name: 'skip', in: 'query', schema: new OA\Schema(type: 'integer', default: 0, minimum: 0)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Post list', content: new OA\JsonContent(ref: '#/components/schemas/PostList')),
            new OA\Response(response: 401, description: 'Missing or invalid API key', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'skip' => ['sometimes', 'integer', 'min:0'],
        ]);

        $limit = (int) ($validated['limit'] ?? 30);
        $skip = (int) ($validated['skip'] ?? 0);

        $addedPosition = 0;
        $posts = $request->user()->posts()
            ->orderedForApi()
            ->get()
            ->each(function (UserPost $post) use (&$addedPosition): void {
                $post->api_id = $post->seed_id ?? UserPost::SNAPSHOT_SIZE + ++$addedPosition;
            });

        return response()->json([
            'posts' => PostResource::collection($posts->slice($skip, $limit)->values()),
            'total' => $posts->count(),
            'skip' => $skip,
            'limit' => $limit,
        ]);
    }

    /**
     * Show a single post from the authenticated user's list.
     */
    #[OA\Get(
        path: '/api/posts/{id}',
        summary: 'Get a single post',
        tags: ['Posts'],
        security: [['ApiKeyAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'The post', content: new OA\JsonContent(ref: '#/components/schemas/Post')),
            new OA\Response(response: 401, description: 'Missing or invalid API key', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 404, description: 'Post not found', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ],
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        // The API id is not the database key: seeded posts live at their
        // snapshot id (1..30) and added posts continue from 31, so resolve
        // the row accordingly instead of using route model binding.
        $post = $id <= UserPost::SNAPSHOT_SIZE
            ? $request->user()->posts()->where('seed_id', $id)->first()
            : $request->user()->posts()
                ->whereNull('seed_id')
                ->orderBy('id')
                ->skip($id - UserPost::SNAPSHOT_SIZE - 1)
                ->first();

        if ($post === null) {
            return response()->json(['message' => "Post with id '{$id}' not found"], 404);
        }

        $post->api_id = $this->apiIdFor($post, $request->user());

        return response()->json(new PostResource($post));
    }

    /**
     * Add a post to the authenticated user's list.
     */
    #[OA\Post(
        path: '/api/posts/add',
        summary: 'Add a post',
        description: 'Adds a post to the authenticated user\'s private list. Only "title" is required.',
        tags: ['Posts'],
        security: [['ApiKeyAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', example: 'My new post'),
                    new OA\Property(property: 'body', type: 'string', example: 'The post body'),
                    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string'), example: ['demo']),
                    new OA\Property(property: 'userId', type: 'integer', example: 1),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'The created post', content: new OA\JsonContent(ref: '#/components/schemas/Post')),
            new OA\Response(response: 400, description: 'Invalid request body', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 401, description: 'Missing or invalid API key', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 429, description: 'Rate limit exceeded', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ],
    )]
    public function store(AddPostRequest $request): JsonResponse
    {
        $post = $request->user()->posts()->create([
            'title' => $request->title,
            'body' => $request->body,
            'tags' => $request->tags,
            'post_user_id' => $request->integer('userId') ?: 1,
        ]);

        $post->api_id = $this->apiIdFor($post, $request->user());

        return response()->json(new PostResource($post));
    }

    /**
     * Compute the API-facing id of a post: seeded posts expose their
     * snapshot id (1..30), user-added posts continue from 31 in insertion
     * order. The database primary key is internal and never exposed.
     */
    private function apiIdFor(UserPost $post, User $user): int
    {
        if ($post->seed_id !== null) {
            return $post->seed_id;
        }

        return UserPost::SNAPSHOT_SIZE + $user->posts()
            ->whereNull('seed_id')
            ->where('id', '<=', $post->id)
            ->count();
    }
}
