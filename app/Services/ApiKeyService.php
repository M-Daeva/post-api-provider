<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\User;

class ApiKeyService
{
    /**
     * Create a new API key for the user (or rotate the existing one) and
     * return the plaintext key. Only the hash is stored.
     */
    public function create(User $user): string
    {
        $plainKey = ApiKey::generate();

        ApiKey::updateOrCreate(
            ['user_id' => $user->id],
            ['key_hash' => ApiKey::hash($plainKey)],
        );

        return $plainKey;
    }
}
