<?php

namespace App\Models;

use Database\Factories\ApiKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'key_hash'])]
class ApiKey extends Model
{
    /** @use HasFactory<ApiKeyFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Generate a new plaintext API key. The plaintext is shown to the user
     * exactly once; only the hash is stored.
     */
    public static function generate(): string
    {
        return 'pk_'.Str::random(48);
    }

    public static function hash(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    public static function findByPlainKey(string $plainKey): ?self
    {
        return static::where('key_hash', self::hash($plainKey))->first();
    }
}
