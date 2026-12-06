<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ApiKeyCreatedNotification;
use App\Services\ApiKeyService;
use App\Services\PostSnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show the dashboard with the API key and plan status.
     */
    public function index(): View
    {
        $user = auth()->user();

        return view('dashboard', [
            'apiKey' => $user->apiKey,
            'activeGrant' => $user->activeGrant(),
            'payments' => $user->payments()->latest()->take(5)->get(),
            'postsCount' => $user->posts()->count(),
            'plainApiKey' => session('plain_api_key'),
        ]);
    }

    /**
     * Create (or rotate) the user's API key and seed their post list.
     */
    public function storeKey(ApiKeyService $keys, PostSnapshotService $snapshot): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $plainKey = $keys->create($user);
        $snapshot->seedFor($user);
        $user->notify(new ApiKeyCreatedNotification);

        return redirect()->route('dashboard')
            ->with('plain_api_key', $plainKey);
    }
}
