<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'body'])]
class Post extends Model
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PostPhoto::class)->orderBy('position');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function activeComments(): HasMany
    {
        return $this->comments()->whereNotNull('body');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(PostLike::class);
    }

    public function canBeViewedBy(?User $viewer): bool
    {
        return $this->author->isDiscoverable() && $this->author->canViewRestrictedProfile($viewer);
    }
}
