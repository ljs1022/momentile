<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'username', 'username_changed_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    public const USERNAME_RULES = ['required', 'string', 'min:3', 'max:30', 'regex:/\A[a-z0-9_]+\z/'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function incomingFollows(): HasMany
    {
        return $this->hasMany(Follow::class, 'followed_id');
    }

    public function outgoingFollows(): HasMany
    {
        return $this->hasMany(Follow::class, 'follower_id');
    }

    public function isDiscoverable(): bool
    {
        return $this->hasVerifiedEmail() && $this->username !== null;
    }

    public function canViewRestrictedProfile(?User $viewer): bool
    {
        return ! $this->is_private || ($viewer?->hasVerifiedEmail() && (
            $viewer->is($this) ||
            $this->incomingFollows()->where('follower_id', $viewer->id)->where('status', Follow::ACCEPTED)->exists()
        ));
    }

    public function profileSummary(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'name' => $this->name,
            'bio' => $this->bio,
            'is_private' => $this->is_private,
            'avatar_url' => $this->avatar_path ? route('profiles.avatar', $this, absolute: false) : null,
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_private' => 'boolean',
            'username_changed_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }
}
