<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A direct message between the bot owner and a user, sent through Shiori.
 * user_id is always the other person, from_owner says who wrote it.
 * translation is the text in the reader's language, translation_locale that language as a dashboard locale.
 */
class OwnerMessage extends Model
{
    protected $fillable = ['user_id', 'from_owner', 'content', 'translation', 'translation_locale', 'delivered', 'read_at'];

    protected function casts(): array
    {
        return [
            'from_owner' => 'boolean',
            'delivered' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    /** Replies from users that the owner hasn't opened yet. */
    public function scopeUnread(Builder $query): void
    {
        $query->where('from_owner', false)->whereNull('read_at');
    }
}
