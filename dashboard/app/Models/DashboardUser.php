<?php

namespace App\Models;

use App\Services\GuildMembers;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\User as Authenticatable;

class DashboardUser extends Authenticatable
{
    protected $table = 'dashboard_users';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['id', 'username', 'global_name', 'avatar'];

    protected $hidden = ['remember_token', 'discord_access_token', 'discord_refresh_token'];

    protected function casts(): array
    {
        return [
            'discord_access_token' => 'encrypted',
            'discord_refresh_token' => 'encrypted',
            'discord_token_expires_at' => 'datetime',
        ];
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->global_name ?: $this->username);
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function () {
            if ($this->avatar) {
                $ext = str_starts_with($this->avatar, 'a_') ? 'gif' : 'png';

                return "https://cdn.discordapp.com/avatars/{$this->id}/{$this->avatar}.{$ext}?size=128";
            }

            $index = intdiv((int) $this->id, 4194304) % 6;

            return "https://cdn.discordapp.com/embed/avatars/{$index}.png";
        });
    }

    /**
     * Loads the user's bot settings, or new unsaved ones with the default language and color.
     */
    public function botSettings(): BotUser
    {
        return BotUser::firstOrNew(['id' => (string) $this->id], [
            'language' => BotUser::DEFAULT_LANGUAGE,
            'color' => BotUser::DEFAULT_COLOR,
        ]);
    }

    /**
     * Finds dashboard users whose username or display name contains the text, sorted by username.
     *
     * @param  list<string>  $exclude  User IDs to leave out.
     * @return Collection<int, self>
     */
    public static function search(string $text, array $exclude = [], int $limit = 10): Collection
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($text)).'%';

        return self::query()
            ->where(fn ($query) => $query->where('username', 'like', $like)->orWhere('global_name', 'like', $like))
            ->whereNotIn('id', $exclude)
            ->orderBy('username')
            ->limit($limit)
            ->get();
    }

    /**
     * Returns the user as the dashboard shows them: ID, name, username and avatar.
     *
     * @return array{id: string, name: string, username: string, avatar: string}
     */
    public function card(): array
    {
        return GuildMembers::userCard([
            'id' => (string) $this->id,
            'username' => $this->username,
            'global_name' => $this->global_name,
            'avatar' => $this->avatar,
        ]);
    }
}
