<?php

namespace App\Http\Controllers;

use App\Services\SupportChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportChatController extends Controller
{
    /**
     * Answer a support chat message.
     */
    public function message(Request $request, SupportChatService $chat): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:500'],
        ]);

        return response()->json([
            'reply' => $chat->answer($validated['message']),
        ]);
    }
}
