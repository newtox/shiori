<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Discord
{
    public const API = 'https://discord.com/api/v10';

    private const API_V9 = 'https://discord.com/api/v9';

    public const PERMISSION_KICK_MEMBERS = 0x2;

    public const PERMISSION_BAN_MEMBERS = 0x4;

    public const PERMISSION_ADMINISTRATOR = 0x8;

    public const PERMISSION_MANAGE_CHANNELS = 0x10;

    public const PERMISSION_MANAGE_GUILD = 0x20;

    public const PERMISSION_VIEW_AUDIT_LOG = 0x80;

    public const PERMISSION_VIEW_CHANNEL = 0x400;

    public const PERMISSION_SEND_MESSAGES = 0x800;

    public const PERMISSION_MANAGE_MESSAGES = 0x2000;

    public const PERMISSION_EMBED_LINKS = 0x4000;

    public const PERMISSION_ATTACH_FILES = 0x8000;

    public const PERMISSION_READ_MESSAGE_HISTORY = 0x10000;

    public const PERMISSION_MENTION_EVERYONE = 0x20000;

    public const PERMISSION_MANAGE_ROLES = 0x10000000;

    public const PERMISSION_MODERATE_MEMBERS = 0x10000000000;

    public const INVITE_PERMISSIONS = self::PERMISSION_MANAGE_CHANNELS
        | self::PERMISSION_MANAGE_GUILD
        | self::PERMISSION_MANAGE_ROLES
        | self::PERMISSION_VIEW_CHANNEL
        | self::PERMISSION_SEND_MESSAGES
        | self::PERMISSION_MANAGE_MESSAGES
        | self::PERMISSION_EMBED_LINKS
        | self::PERMISSION_ATTACH_FILES
        | self::PERMISSION_READ_MESSAGE_HISTORY
        | self::PERMISSION_MENTION_EVERYONE
        | self::PERMISSION_KICK_MEMBERS
        | self::PERMISSION_BAN_MEMBERS
        | self::PERMISSION_VIEW_AUDIT_LOG
        | self::PERMISSION_MODERATE_MEMBERS;

    // The member list is fetched 1000 at a time; capped so huge servers don't need dozens of API calls per page view.
    public const MEMBER_LIMIT = 5000;

    public function __construct(
        private readonly ?string $clientId,
        private readonly ?string $clientSecret,
        private readonly ?string $redirectUri,
        private readonly ?string $botToken,
    ) {}

    public function authorizeUrl(string $state): string
    {
        return 'https://discord.com/oauth2/authorize?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'identify guilds',
            'state' => $state,
            'prompt' => 'none',
        ]);
    }

    /**
     * Builds the link to add the bot with all permissions it needs.
     * With a server ID, Discord preselects that server and doesn't let the user pick another one.
     */
    public function inviteUrl(?string $guildId = null): string
    {
        return 'https://discord.com/oauth2/authorize?'.http_build_query(array_filter([
            'client_id' => $this->clientId,
            'scope' => 'bot applications.commands',
            'permissions' => self::INVITE_PERMISSIONS,
            'guild_id' => $guildId,
            'disable_guild_select' => $guildId ? 'true' : null,
        ]));
    }

    public function exchangeCode(string $code): array
    {
        return Http::asForm()
            ->acceptJson()
            ->post(self::API.'/oauth2/token', [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri,
            ])
            ->throw()
            ->json();
    }

    public function refreshToken(string $refreshToken): array
    {
        return Http::asForm()
            ->acceptJson()
            ->post(self::API.'/oauth2/token', [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ])
            ->throw()
            ->json();
    }

    public function currentUser(string $accessToken): array
    {
        return $this->asUser($accessToken)->get('/users/@me')->throw()->json();
    }

    public function currentUserGuilds(string $accessToken): array
    {
        return $this->asUser($accessToken)->get('/users/@me/guilds')->throw()->json();
    }

    /**
     * Returns the IDs of all servers the bot is on, as keys for fast lookups. Cached for a minute.
     *
     * @return array<string, true>
     */
    public function botGuildIds(): array
    {
        return Cache::remember('discord:bot:guild-ids', 60, function () {
            $ids = [];
            $after = null;

            do {
                $page = $this->asBot()
                    ->get('/users/@me/guilds', array_filter(['limit' => 200, 'after' => $after]))
                    ->throw()
                    ->json();

                foreach ($page as $guild) {
                    $ids[$guild['id']] = true;
                }

                $after = end($page)['id'] ?? null;
            } while (count($page) === 200);

            return $ids;
        });
    }

    public function botUser(): array
    {
        return Cache::remember('discord:bot:user', 3600, fn () => $this->asBot()->get('/users/@me')->throw()->json());
    }

    public function botAvatarUrl(): ?string
    {
        $url = Cache::remember('discord:bot:avatar-url', 600, function () {
            try {
                $bot = $this->botUser();
            } catch (\Throwable) {
                return '';
            }

            return isset($bot['avatar'])
                ? "https://cdn.discordapp.com/avatars/{$bot['id']}/{$bot['avatar']}.png?size=128"
                : '';
        });

        return $url ?: null;
    }

    /**
     * Loads a Discord user by ID. Cached for ten minutes.
     *
     * @return array<string, mixed>
     */
    public function user(string $userId): array
    {
        return Cache::remember("discord:user:{$userId}:profile", 600, fn () => $this->asBot()->get("/users/{$userId}")->throw()->json());
    }

    /**
     * Sends a message and returns its ID.
     *
     * @param  string  $channelId
     * @param  array<string, mixed>  $payload  Message as the Discord API expects it.
     */
    public function sendMessage(string $channelId, array $payload): ?string
    {
        return $this->asBot()->post("/channels/{$channelId}/messages", $payload)->throw()->json('id');
    }

    public function editMessage(string $channelId, string $messageId, array $payload): void
    {
        $this->asBot()->patch("/channels/{$channelId}/messages/{$messageId}", $payload)->throw();
    }

    public function applicationCommands(): array
    {
        $appId = config('services.discord.client_id');

        return Cache::remember('discord:application:commands', 3600, fn () => $this->asBot()
            ->get("/applications/{$appId}/commands", ['with_localizations' => 'true'])
            ->throw()
            ->json());
    }

    /**
     * Gets fresh links for Discord attachment URLs, because those expire after a while.
     *
     * @param  list<string>  $urls
     * @return array<string, string> Old URL => new URL.
     */
    public function refreshAttachmentUrls(array $urls): array
    {
        if ($urls === []) {
            return [];
        }

        return collect($this->asBot()->post('/attachments/refresh-urls', ['attachment_urls' => array_values($urls)])->throw()->json('refreshed_urls', []))
            ->mapWithKeys(fn (array $entry) => [$entry['original'] => $entry['refreshed']])
            ->all();
    }

    /**
     * Deletes a message. A message that is already gone counts as deleted.
     */
    public function deleteMessage(string $channelId, string $messageId): void
    {
        $response = $this->asBot()->delete("/channels/{$channelId}/messages/{$messageId}");
        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    /**
     * Loads the server's channels. Cached for 30 seconds, see forgetGuildCache().
     *
     * @return list<array<string, mixed>>
     */
    public function guildChannels(string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:channels", 30, fn () => $this->asBot()->get("/guilds/{$guildId}/channels")->throw()->json());
    }

    /**
     * Loads the server's roles. Cached for 30 seconds, see forgetGuildCache().
     *
     * @return list<array<string, mixed>>
     */
    public function guildRoles(string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:roles", 30, fn () => $this->asBot()->get("/guilds/{$guildId}/roles")->throw()->json());
    }

    public function guildEmojis(string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:emojis", 30, fn () => $this->asBot()->get("/guilds/{$guildId}/emojis")->throw()->json());
    }

    public function botMember(string $guildId): array
    {
        $botId = $this->botUser()['id'];

        return Cache::remember("discord:guild:{$guildId}:bot-member", 30, fn () => $this->asBot()->get("/guilds/{$guildId}/members/{$botId}")->throw()->json());
    }

    /**
     * Changes the bot's server profile. Name style changes are sent to API v9.
     *
     * @param  string  $guildId
     * @param  array<string, mixed>  $payload
     */
    public function updateBotMember(string $guildId, array $payload): void
    {
        $path = "/guilds/{$guildId}/members/@me";
        $this->asBot()->patch(array_key_exists('display_name_font_id', $payload) ? self::API_V9.$path : $path, $payload)->throw();
        Cache::forget("discord:guild:{$guildId}:bot-member");
    }

    public function guildInfo(string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:info", 300, fn () => $this->asBot()->get("/guilds/{$guildId}", ['with_counts' => 'true'])->throw()->json());
    }

    /**
     * Loads the server's members, 1000 per request and at most MEMBER_LIMIT. Cached for two minutes.
     *
     * @return list<array<string, mixed>>
     */
    public function guildMembers(string $guildId): array
    {
        return Cache::remember("discord:guild:{$guildId}:members", 120, function () use ($guildId) {
            $members = [];
            $after = '0';

            do {
                $page = $this->asBot()
                    ->get("/guilds/{$guildId}/members", ['limit' => 1000, 'after' => $after])
                    ->throw()
                    ->json();

                array_push($members, ...$page);
                $after = end($page)['user']['id'] ?? null;
            } while (count($page) === 1000 && count($members) < self::MEMBER_LIMIT);

            return $members;
        });
    }

    public function searchGuildMembers(string $guildId, string $query): array
    {
        return Cache::remember('discord:guild:'.$guildId.':search:'.md5($query), 60, fn () => $this->asBot()
            ->get("/guilds/{$guildId}/members/search", ['query' => $query, 'limit' => 100])
            ->throw()
            ->json());
    }

    /**
     * Loads one member, or null if the user isn't on the server.
     *
     * @return array<string, mixed>|null
     */
    public function guildMember(string $guildId, string $userId): ?array
    {
        $response = $this->asBot()->get("/guilds/{$guildId}/members/{$userId}");

        return $response->status() === 404 ? null : $response->throw()->json();
    }

    /**
     * Loads a ban, or null if the user isn't banned.
     *
     * @return array<string, mixed>|null
     */
    public function guildBan(string $guildId, string $userId): ?array
    {
        $response = $this->asBot()->get("/guilds/{$guildId}/bans/{$userId}");

        return $response->status() === 404 ? null : $response->throw()->json();
    }

    public function addMemberRole(string $guildId, string $userId, string $roleId, string $reason): void
    {
        $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->put("/guilds/{$guildId}/members/{$userId}/roles/{$roleId}")->throw();
    }

    public function removeMemberRole(string $guildId, string $userId, string $roleId, string $reason): void
    {
        $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->delete("/guilds/{$guildId}/members/{$userId}/roles/{$roleId}")->throw();
    }

    /**
     * Opens a direct message channel with the user and sends the message. Returns the message ID.
     *
     * @param  string  $userId
     * @param  array<string, mixed>  $payload  Message as the Discord API expects it.
     */
    public function sendDirectMessage(string $userId, array $payload): ?string
    {
        $channelId = $this->asBot()->post('/users/@me/channels', ['recipient_id' => $userId])->throw()->json('id');

        return $this->sendMessage($channelId, $payload);
    }

    public function createChannel(string $guildId, array $payload, string $reason): array
    {
        return $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->post("/guilds/{$guildId}/channels", $payload)->throw()->json();
    }

    public function createRole(string $guildId, array $payload, string $reason): array
    {
        return $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->post("/guilds/{$guildId}/roles", $payload)->throw()->json();
    }

    /**
     * Deletes a channel. A channel that is already gone counts as deleted.
     */
    public function deleteChannel(string $channelId, string $reason): void
    {
        $response = $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->delete("/channels/{$channelId}");
        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    /**
     * Deletes a role. A role that is already gone counts as deleted.
     */
    public function deleteRole(string $guildId, string $roleId, string $reason): void
    {
        $response = $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->delete("/guilds/{$guildId}/roles/{$roleId}");
        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    /**
     * Sets the permission overwrite of a role or member in a channel.
     *
     * @param  string  $channelId
     * @param  string  $targetId  ID of the role or member.
     * @param  int  $type  0 for a role, 1 for a member.
     * @param  int  $allow  Permission bits to allow.
     * @param  int  $deny  Permission bits to deny.
     * @param  string  $reason  Shown in the server's audit log.
     */
    public function setChannelPermission(string $channelId, string $targetId, int $type, int $allow, int $deny, string $reason): void
    {
        $this->asBot()->withHeaders(['X-Audit-Log-Reason' => rawurlencode($reason)])
            ->put("/channels/{$channelId}/permissions/{$targetId}", [
                'type' => $type,
                'allow' => (string) $allow,
                'deny' => (string) $deny,
            ])->throw();
    }

    /**
     * Loads the server's AutoMod rules. Anything that isn't a list of rules is treated as no rules.
     *
     * @return list<array<string, mixed>>
     */
    public function autoModRules(string $guildId): array
    {
        $rules = $this->asBot()->get("/guilds/{$guildId}/auto-moderation/rules")->throw()->json();

        return is_array($rules) && array_is_list($rules) ? array_values(array_filter($rules, 'is_array')) : [];
    }

    public function createAutoModRule(string $guildId, array $rule): string
    {
        return (string) $this->asBot()->post("/guilds/{$guildId}/auto-moderation/rules", $rule)->throw()->json('id');
    }

    /**
     * Updates a rule. Returns false if the rule doesn't exist anymore.
     *
     * @param  string  $guildId
     * @param  string  $ruleId
     * @param  array<string, mixed>  $rule
     */
    public function updateAutoModRule(string $guildId, string $ruleId, array $rule): bool
    {
        $response = $this->asBot()->patch("/guilds/{$guildId}/auto-moderation/rules/{$ruleId}", $rule);
        if ($response->status() === 404) {
            return false;
        }
        $response->throw();

        return true;
    }

    public function deleteAutoModRule(string $guildId, string $ruleId): void
    {
        $response = $this->asBot()->delete("/guilds/{$guildId}/auto-moderation/rules/{$ruleId}");
        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    public function leaveGuild(string $guildId): void
    {
        $response = $this->asBot()->delete("/users/@me/guilds/{$guildId}");
        if ($response->status() !== 404) {
            $response->throw();
        }
        Cache::forget('discord:bot:guild-ids');
    }

    /**
     * Clears the cached channels, roles, emojis and bot member of a server, e.g. after the setup changed them.
     */
    public function forgetGuildCache(string $guildId): void
    {
        foreach (['channels', 'roles', 'emojis', 'bot-member', 'info', 'members'] as $key) {
            Cache::forget("discord:guild:{$guildId}:{$key}");
        }
    }

    private function asUser(string $accessToken): PendingRequest
    {
        return $this->client()->withToken($accessToken);
    }

    private function asBot(): PendingRequest
    {
        if (! $this->botToken) {
            throw new RuntimeException('DISCORD_BOT_TOKEN is not set.');
        }

        return $this->client()->withToken($this->botToken, 'Bot');
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->acceptJson()
            ->timeout(10)
            ->withUserAgent('DiscordBot (https://github.com/newtox/shiori, 1.0) ShioriDashboard')

            ->retry(2, function (int $attempt, \Throwable $e) {
                if ($e instanceof RequestException && $e->response->status() === 429) {
                    return (int) ceil(((float) $e->response->json('retry_after', 1)) * 1000);
                }

                return 200;
            }, fn (\Throwable $e) => $e instanceof RequestException && $e->response->status() === 429, throw: false);
    }
}
