<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

#[Fillable(['name', 'login', 'email', 'password', 'google_id', 'last_api_request_at', 'deletion_warned_at', 'whatsapp_phone'])]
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

    /**
     * Normalize the WhatsApp phone to international digits whenever it is set
     * (formatting characters are dropped, E.164-style digits are kept).
     */
    protected function whatsappPhone(): Attribute
    {
        return Attribute::set(
            fn (?string $value) => $value === null ? null : preg_replace('/\D/', '', $value),
        );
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

    /**
     * The WhatsApp chat id used to deliver notifications to this user, or null
     * when no WhatsApp phone is stored.
     */
    public function whatsappPhoneChatId(): ?string
    {
        return $this->whatsapp_phone === null ? null : $this->whatsapp_phone.'@c.us';
    }

    /**
     * Route notifications for the WhatsApp channel.
     */
    public function routeNotificationForWhatsApp(Notification $notification): ?string
    {
        return $this->whatsappPhoneChatId();
    }
}
