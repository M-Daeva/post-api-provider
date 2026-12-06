<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

#[Fillable(['name', 'login', 'email', 'password', 'google_id', 'last_api_request_at', 'deletion_warned_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_api_request_at' => 'datetime',
            'deletion_warned_at' => 'datetime',
        ];
    }

    public function apiKey(): HasOne
    {
        return $this->hasOne(ApiKey::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(UserPost::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    public function hasActivePaidPeriod(): bool
    {
        return $this->activeGrant() !== null;
    }

    public function activeGrant(): ?AccessGrant
    {
        return $this->grants()->where('expires_at', '>', now())->latest('expires_at')->first();
    }

    public function isExemptFromInactivityDeletion(): bool
    {
        return $this->hasActivePaidPeriod();
    }

    public function maxRequestsPerMinute(): int
    {
        $tier = $this->hasActivePaidPeriod() ? 'paid' : 'free';

        return (int) config("api.rate_limits.{$tier}");
    }

    public function lastActivityAt(): Carbon
    {
        return $this->last_api_request_at ?? $this->created_at;
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }
}
