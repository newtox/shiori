<?php

namespace App\Services;

use App\Models\BlacklistEntry;
use App\Models\DashboardUser;
use App\Models\TicketType;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;

class GuildAccess
{
    public const ACTION_PERMISSIONS = [
        'warn' => Discord::PERMISSION_MODERATE_MEMBERS,
        'timeout' => Discord::PERMISSION_MODERATE_MEMBERS,
        'untimeout' => Discord::PERMISSION_MODERATE_MEMBERS,
        'kick' => Discord::PERMISSION_KICK_MEMBERS,
        'ban' => Discord::PERMISSION_BAN_MEMBERS,
        'unban' => Discord::PERMISSION_BAN_MEMBERS,
    ];

    private const MODERATION_PERMISSIONS = Discord::PERMISSION_KICK_MEMBERS
        | Discord::PERMISSION_BAN_MEMBERS
        | Discord::PERMISSION_VIEW_AUDIT_LOG
        | Discord::PERMISSION_MODERATE_MEMBERS;

    public function __construct(
        private readonly Discord $discord,
        private readonly DiscordTokens $tokens,
    ) {}

    /**
     * Loads the user's Discord servers with what they may do there. Blacklisted servers are left out,
     * manageable ones come first. The list from Discord is cached for five minutes, fresh skips the cache.
     *
     * @return list<array{id: string, name: string, icon: ?string, icon_url: ?string, owner: bool, manage: bool, moderate: bool, appeals: bool, actions: list<string>, has_bot: bool}>
     */
    public function guilds(DashboardUser $user, bool $fresh = false): array
    {
        $cacheKey = "discord:user:{$user->id}:guilds";

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        $guilds = Cache::remember($cacheKey, 300, function () use ($user) {
            $token = $this->tokens->accessToken($user);

            try {
                return $this->discord->currentUserGuilds($token);
            } catch (RequestException $e) {
                if ($e->response->status() === 401) {
                    $this->tokens->forget($user);
                    throw new MissingDiscordToken;
                }
                throw $e;
            }
        });

        $botGuilds = $this->discord->botGuildIds();
        $blocked = array_flip(BlacklistEntry::blockedGuildIds());

        return collect($guilds)
            ->reject(fn (array $g) => isset($blocked[$g['id']]))
            ->map(fn (array $g) => [
                'id' => $g['id'],
                'name' => $g['name'],
                'icon' => $g['icon'] ?? null,
                'icon_url' => isset($g['icon'])
                    ? "https://cdn.discordapp.com/icons/{$g['id']}/{$g['icon']}.png?size=128"
                    : null,
                'owner' => (bool) ($g['owner'] ?? false),
                'manage' => self::canManageByPermissions($g),
                'moderate' => self::canModerateByPermissions($g),
                'appeals' => self::canHandleAppealsByPermissions($g),
                'actions' => self::actionsByPermissions($g),
                'has_bot' => isset($botGuilds[$g['id']]),
            ])
            ->sortBy([['manage', 'desc'], fn ($a, $b) => strcasecmp($a['name'], $b['name'])])
            ->values()
            ->all();
    }

    /**
     * Returns the servers the user can manage, whether the bot is on them or not.
     *
     * @return list<array<string, mixed>>
     */
    public function manageableGuilds(DashboardUser $user, bool $fresh = false): array
    {
        return collect($this->guilds($user, $fresh))
            ->where('manage', true)
            ->sortBy([['has_bot', 'desc'], fn ($a, $b) => strcasecmp($a['name'], $b['name'])])
            ->values()
            ->all();
    }

    /**
     * Returns the servers the bot is on, the ones that can be opened in the dashboard.
     *
     * @return list<array<string, mixed>>
     */
    public function dashboardGuilds(DashboardUser $user, bool $fresh = false): array
    {
        return collect($this->guilds($user, $fresh))->where('has_bot', true)->values()->all();
    }

    /**
     * Returns the server if the bot is on it and the user can manage it, otherwise null.
     *
     * @return array<string, mixed>|null
     */
    public function find(DashboardUser $user, string $guildId): ?array
    {
        $guild = $this->findMember($user, $guildId);

        return $guild !== null && $guild['manage'] ? $guild : null;
    }

    /**
     * Returns the server if the bot is on it and the user has the ability, otherwise null.
     *
     * @param  DashboardUser  $user
     * @param  string  $guildId
     * @param  string  $ability  manage, moderate or appeals.
     * @return array<string, mixed>|null
     */
    public function findWith(DashboardUser $user, string $guildId, string $ability): ?array
    {
        $guild = $this->findMember($user, $guildId);

        return $guild !== null && $guild[$ability] ? $guild : null;
    }

    /**
     * Returns the server if the bot is on it and the user is a member, otherwise null.
     *
     * @return array<string, mixed>|null
     */
    public function findMember(DashboardUser $user, string $guildId): ?array
    {
        return collect($this->dashboardGuilds($user))->firstWhere('id', $guildId);
    }

    /**
     * Finds the ticket types the user may handle because one of their roles is set on the type.
     * Returns null if the user can manage the server, because then they may handle all of them.
     *
     * @param  DashboardUser  $user
     * @param  array<string, mixed>  $guild  A server from guilds().
     * @return list<int>|null
     */
    public function ticketTypeIds(DashboardUser $user, array $guild): ?array
    {
        if ($guild['manage']) {
            return null;
        }

        $types = TicketType::query()->where('guild', $guild['id'])->get(['id', 'roles'])
            ->filter(fn (TicketType $type) => $type->roleIds() !== []);

        if ($types->isEmpty()) {
            return [];
        }

        $roles = $this->memberRoleIds($user, $guild['id']);

        return $types
            ->filter(fn (TicketType $type) => array_intersect($type->roleIds(), $roles) !== [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Checks whether the user may handle at least one ticket type on the server.
     *
     * @param  DashboardUser  $user
     * @param  array<string, mixed>  $guild  A server from guilds().
     */
    public function canSeeTickets(DashboardUser $user, array $guild): bool
    {
        $ids = $this->ticketTypeIds($user, $guild);

        return $ids === null || $ids !== [];
    }

    /**
     * Checks for the Manage Server permission. Owners and admins always pass.
     *
     * @param  array<string, mixed>  $guild  A server as Discord returns it for the user.
     */
    public static function canManageByPermissions(array $guild): bool
    {
        return self::allows($guild, Discord::PERMISSION_MANAGE_GUILD);
    }

    /**
     * Checks whether the user may moderate: manage the server, or kick, ban, time out or view the audit log.
     *
     * @param  array<string, mixed>  $guild  A server as Discord returns it for the user.
     */
    public static function canModerateByPermissions(array $guild): bool
    {
        return self::canManageByPermissions($guild) || self::allows($guild, self::MODERATION_PERMISSIONS, any: true);
    }

    /**
     * Checks whether the user may handle unban appeals: manage the server or ban members.
     *
     * @param  array<string, mixed>  $guild  A server as Discord returns it for the user.
     */
    public static function canHandleAppealsByPermissions(array $guild): bool
    {
        return self::canManageByPermissions($guild) || self::allows($guild, Discord::PERMISSION_BAN_MEMBERS);
    }

    /**
     * Returns the moderation actions the user's permissions allow, e.g. warn or ban.
     *
     * @param  array<string, mixed>  $guild  A server as Discord returns it for the user.
     * @return list<string>
     */
    public static function actionsByPermissions(array $guild): array
    {
        return array_keys(array_filter(self::ACTION_PERMISSIONS, fn (int $bit) => self::allows($guild, $bit)));
    }

    /**
     * Checks permission bits. Owners and admins always pass.
     *
     * @param  array<string, mixed>  $guild  A server as Discord returns it for the user.
     * @param  int  $bits
     * @param  bool  $any  Pass if one of the bits is set instead of all of them.
     */
    private static function allows(array $guild, int $bits, bool $any = false): bool
    {
        if ($guild['owner'] ?? false) {
            return true;
        }

        $permissions = (int) ($guild['permissions'] ?? 0);

        if (($permissions & Discord::PERMISSION_ADMINISTRATOR) === Discord::PERMISSION_ADMINISTRATOR) {
            return true;
        }

        return $any ? ($permissions & $bits) !== 0 : ($permissions & $bits) === $bits;
    }

    /**
     * Returns the user's role IDs on the server, cached for five minutes. Empty if they can't be loaded.
     *
     * @return list<string>
     */
    private function memberRoleIds(DashboardUser $user, string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:member:{$user->id}:roles", 300, function () use ($user, $guildId) {
            try {
                return $this->discord->guildMember($guildId, (string) $user->id)['roles'] ?? [];
            } catch (RequestException) {
                return [];
            }
        });
    }
}
