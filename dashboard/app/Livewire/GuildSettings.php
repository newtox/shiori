<?php

namespace App\Livewire;

use App\Livewire\Concerns\GuildSettings\AutoModSettings;
use App\Livewire\Concerns\GuildSettings\CommunitySettings;
use App\Livewire\Concerns\GuildSettings\GeneralSettings;
use App\Livewire\Concerns\GuildSettings\ProtectionSettings;
use App\Livewire\Concerns\GuildSettings\TicketSettings;
use App\Models\Guild;
use App\Models\TagGuildBlock;
use App\Services\AutoMod;
use App\Services\BotProfile as BotProfiles;
use App\Services\DataDeletion;
use App\Services\Discord;
use App\Services\GuildAccess;
use App\Services\ReadOnlyChannels;
use App\Services\SetupMessages;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class GuildSettings extends Component
{
    use GeneralSettings, CommunitySettings, ProtectionSettings, AutoModSettings, TicketSettings;

    private const TEXT_CHANNEL_TYPES = [0, 5];

    private const CATEGORY_TYPE = 4;

    public const STARBOARD = 'starboard';

    public const SECTIONS = ['welcome', 'goodbye', 'autorole', 'language', 'botprofile', 'levels', 'streams', 'liverole', 'tags', 'events', 'starboard', 'moderation', 'verification', 'links', 'automod', 'raid', 'readonly', 'tickets'];

    public const WITHOUT_DISCORD_DATA = ['language', 'botprofile', 'tags', 'events', 'raid'];

    public const WITHOUT_RESET = ['events'];

    public const STARBOARD_EMOJIS = ['⭐', '🌟', '🔥', '💀', '😂', '❤️'];

    private const EMOJI_PATTERN = '/^(<a?:\w{2,32}:\d{15,22}>|[^\s<>:A-Za-z]{1,16})$/u';

    public const GROUPS = [
        'general' => ['welcome' => 'welcome', 'goodbye' => 'bye', 'autorole' => 'autorole', 'language' => 'globe', 'botprofile' => 'sparkles'],
        'community' => ['levels' => 'level', 'streams' => 'stream', 'liverole' => 'live', 'tags' => 'tag', 'events' => 'calendar'],
        'safety' => ['moderation' => 'shield', 'verification' => 'lock', 'links' => 'link', 'automod' => 'filter', 'raid' => 'alert', 'readonly' => 'thread', 'tickets' => 'ticket'],
    ];

    public const LEGACY_SECTIONS = ['general' => 'welcome', 'protection' => 'verification'];

    #[Locked]
    public string $section = 'welcome';

    #[Locked]
    public string $guildId;

    #[Locked]
    public string $guildName;

    #[Locked]
    public ?string $guildIcon = null;

    public function mount(array $guild, string $section = 'welcome'): void
    {
        $this->section = in_array($section, self::SECTIONS, true) ? $section : 'welcome';
        $this->guildId = $guild['id'];
        $this->guildName = $guild['name'];
        $this->guildIcon = $guild['icon_url'];

        $this->loadFromDatabase();
    }

    public function loadFromDatabase(): void
    {
        $row = Guild::forDiscordId($this->guildId);

        $this->loadGeneralSettings($row);
        $this->loadCommunitySettings($row);
        $this->loadProtectionSettings($row);
        $this->loadAutoModSettings($row);
        $this->loadTicketSettings($row);

        $this->resetValidation();
    }

    #[On('auto-setup-done')]
    public function reloadAfterAutoSetup(): void
    {
        app(Discord::class)->forgetGuildCache($this->guildId);
        $this->loadFromDatabase();
    }

    public function discard(): void
    {
        $this->loadFromDatabase();
    }

    public function refreshDiscordData(): void
    {
        app(Discord::class)->forgetGuildCache($this->guildId);
    }

    /**
     * Validates and saves the open settings section, then does what the section needs on Discord:
     * updates the posted messages after a language change, locks threads in read-only channels
     * and syncs the AutoMod rules. Problems are shown as notices instead of errors.
     */
    public function save(): void
    {
        $discord = app(Discord::class);

        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        $channelIds = collect($this->channelGroups($discord))->flatMap(fn ($g) => array_column($g['channels'], 'id'))->all();
        $categoryIds = array_column($this->categories($discord), 'id');
        $allRoles = collect($this->roles($discord));
        $roleIds = $allRoles->where('assignable', true)->pluck('id')->all();
        $mentionableRoleIds = $allRoles->pluck('id')->all();

        $this->forgetDeletedChannels(array_column($discord->guildChannels($this->guildId), 'id'));

        $ids = [$channelIds, $categoryIds, $roleIds, $mentionableRoleIds];
        $rules = $this->generalSettingsRules(...$ids)
            + $this->communitySettingsRules(...$ids)
            + $this->protectionSettingsRules(...$ids)
            + $this->autoModSettingsRules(...$ids)
            + $this->ticketSettingsRules(...$ids);

        $sectionRules = $rules[$this->section];
        if ($sectionRules !== []) {
            $this->validate($sectionRules, $this->validationMessages());
        }

        $fields = $this->generalSettingsFields($this->section)
            ?? $this->communitySettingsFields($this->section)
            ?? $this->protectionSettingsFields($this->section)
            ?? $this->autoModSettingsFields($this->section)
            ?? $this->ticketSettingsFields($this->section)
            ?? throw new \UnhandledMatchError($this->section);

        $row = Guild::forDiscordId($this->guildId);
        $previousLanguage = $row->language;
        $row->fill($fields);
        $row->rememberLanguage();
        $row->save();

        $this->languageNotice = null;
        if ($this->section === 'language' && $previousLanguage !== null && $previousLanguage !== $row->language) {
            $updated = rescue(fn () => app(SetupMessages::class)->refreshLanguage($row, $this->guildName), [], report: false);
            if ($updated !== []) {
                $this->languageNotice = __('guild.language_messages_updated', [
                    'messages' => implode(', ', array_map(fn (string $key) => __('guild.language_message_'.$key), $updated)),
                ]);
            }
        }

        $this->readonlyNotice = null;
        if ($this->section === 'readonly' && $row->readonly_threads) {
            $result = rescue(fn () => app(ReadOnlyChannels::class)->lock($this->guildId, __('protection.readonly_reason', ['user' => Auth::user()->display_name])), null, report: false);
            $this->readonlyNotice = match (true) {
                $result === null => __('protection.readonly_failed_all'),
                $result['failed'] > 0 => trans_choice('protection.readonly_failed', $result['failed'], ['count' => $result['failed']]),
                default => trans_choice('protection.readonly_locked', $result['locked'], ['count' => $result['locked']]),
            };
        }

        $this->automodNotice = null;
        if (in_array($this->section, ['links', 'automod', 'moderation'], true)) {
            $failed = app(AutoMod::class)->sync($row);
            if ($failed !== []) {
                $reason = collect(['permission', 'taken', 'keyword_limit'])->first(fn (string $reason) => in_array($reason, $failed, true)) ?? 'other';
                $this->automodNotice = __('automod.failed_'.$reason, [
                    'rules' => implode(', ', array_map(fn (string $key) => __('automod.rule_'.$key), array_keys($failed))),
                ]);
            }
        }

        $this->loadFromDatabase();
        $this->dispatch('saved');
    }

    public function resetSection(DataDeletion $deletion): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);
        abort_if(in_array($this->section, self::WITHOUT_RESET, true), 404);

        $deletion->resetSection($this->guildId, $this->section);
        $this->loadFromDatabase();
        $this->dispatch('auto-setup-done');
        $this->dispatch('saved');
    }

    public function render()
    {
        $discord = app(Discord::class);

        try {
            $channelGroups = $this->channelGroups($discord);
            $categories = $this->categories($discord);
            $roles = $this->roles($discord);
            $bot = $discord->botUser();
            $loadError = null;
        } catch (RequestException $e) {
            report($e);
            $channelGroups = $categories = $roles = [];
            $bot = null;
            $loadError = __('guild.load_error', ['status' => $e->response->status()]);
        }

        $user = Auth::user();
        $botMember = in_array($this->section, ['welcome', 'goodbye'], true) && $bot !== null
            ? rescue(fn () => $discord->botMember($this->guildId), [], report: false)
            : [];

        $channelNames = [];
        foreach ($channelGroups as $group) {
            foreach ($group['channels'] as $channel) {
                $channelNames[$channel['id']] = $channel['name'];
            }
        }

        $roleMap = [];
        foreach ($roles as $role) {
            $roleMap[$role['id']] = ['name' => $role['name'], 'color' => $role['color']];
        }

        return view('livewire.guild-settings', [
            'botVerified' => $bot !== null && BotProfiles::isVerified($bot),
            'blockedTags' => TagGuildBlock::query()->with('tag')->where('guild', $this->guildId)->get()
                ->filter(fn ($block) => $block->tag !== null),
            'channelGroups' => $channelGroups,
            'categories' => $categories,
            'roles' => $roles,
            'loadError' => $loadError,
            'automodTemplates' => $this->section === 'automod'
                ? collect(array_keys(config('app.locales')))->mapWithKeys(fn (string $locale) => [$locale => collect(AutoMod::TEMPLATES)->mapWithKeys(fn (string $template) => [$template => AutoMod::template($template, $locale)])->all()])->all()
                : [],
            'readonlyChannels' => $this->section === 'readonly' && $loadError === null
                ? rescue(fn () => app(ReadOnlyChannels::class)->list($this->guildId), [], report: false)
                : [],
            'automodConflicts' => $this->section === 'automod' && $loadError === null ? app(AutoMod::class)->conflicts(Guild::forDiscordId($this->guildId)) : [],
            'serverEmojis' => $this->section === self::STARBOARD && $loadError === null
                ? rescue(fn () => collect($discord->guildEmojis($this->guildId))
                    ->filter(fn ($e) => ($e['available'] ?? true) && isset($e['id']))
                    ->take(40)
                    ->map(fn ($e) => [
                        'code' => (($e['animated'] ?? false) ? '<a:' : '<:').$e['name'].':'.$e['id'].'>',
                        'name' => $e['name'],
                        'url' => 'https://cdn.discordapp.com/emojis/'.$e['id'].'.'.(($e['animated'] ?? false) ? 'gif' : 'webp').'?size=48',
                    ])
                    ->values()
                    ->all(), [], report: false)
                : [],
            'previewContext' => [
                'username' => $user->username,
                'displayName' => $user->display_name,
                'server' => $this->guildName,
                'todayAt' => __('guild.today_at'),
                'unknownChannel' => __('guild.unknown_channel'),
                'unknownRole' => __('guild.unknown_role'),
                'unknownUser' => __('guild.unknown_user'),
                'channels' => (object) $channelNames,
                'roles' => (object) $roleMap,
                'botName' => $botMember['nick'] ?? $bot['global_name'] ?? $bot['username'] ?? 'Shiori',
                'botAvatar' => match (true) {
                    isset($botMember['avatar']) => "https://cdn.discordapp.com/guilds/{$this->guildId}/users/{$bot['id']}/avatars/{$botMember['avatar']}.png?size=80",
                    isset($bot['avatar']) => "https://cdn.discordapp.com/avatars/{$bot['id']}/{$bot['avatar']}.png?size=80",
                    default => 'https://cdn.discordapp.com/embed/avatars/0.png',
                },
            ],
        ]);
    }

    /**
     * Clears channel fields whose channel no longer exists on Discord, so the form can be saved again.
     *
     * @param  list<string>  $existingIds
     */
    private function forgetDeletedChannels(array $existingIds): void
    {
        foreach (['welcomeChannel', 'byeChannel', 'levelupChannel', 'streamChannel', 'starboardChannel', 'modlogChannel', 'verifyChannel', 'ticketCategory', 'ticketLogChannel', 'ticketPanelChannel'] as $property) {
            if ($this->{$property} && ! in_array($this->{$property}, $existingIds, true)) {
                $this->{$property} = null;
            }
        }
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function categories(Discord $discord): array
    {
        return collect($discord->guildChannels($this->guildId))
            ->where('type', self::CATEGORY_TYPE)
            ->sortBy('position')
            ->map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']])
            ->values()
            ->all();
    }

    /**
     * Returns the server's text channels grouped by category, in the order Discord shows them.
     * Channels without a category come first.
     *
     * @return list<array{name: ?string, position: int, channels: list<array{id: string, name: string}>}>
     */
    private function channelGroups(Discord $discord): array
    {
        $all = collect($discord->guildChannels($this->guildId));

        $categories = $all->where('type', self::CATEGORY_TYPE)->keyBy('id');

        return $all
            ->whereIn('type', self::TEXT_CHANNEL_TYPES)
            ->groupBy(fn ($c) => $c['parent_id'] ?? '')
            ->map(fn ($channels, $parentId) => [
                'name' => $categories[$parentId]['name'] ?? null,
                'position' => $parentId === '' ? -1 : ($categories[$parentId]['position'] ?? 999),
                'channels' => $channels->sortBy('position')
                    ->map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']])
                    ->values()->all(),
            ])
            ->sortBy('position')
            ->values()
            ->all();
    }

    /**
     * Returns the server's roles for the role pickers, highest first. @everyone and bot roles are left out.
     * Assignable means the role is below the bot's highest role, so the bot can give it to members.
     *
     * @return list<array{id: string, name: string, color: ?string, assignable: bool}>
     */
    private function roles(Discord $discord): array
    {
        $roles = collect($discord->guildRoles($this->guildId));
        $botRoleIds = $discord->botMember($this->guildId)['roles'] ?? [];
        $botTop = $roles->whereIn('id', $botRoleIds)->max('position') ?? 0;

        return $roles
            ->reject(fn ($r) => $r['id'] === $this->guildId || ($r['managed'] ?? false))
            ->sortByDesc('position')
            ->map(fn ($r) => [
                'id' => $r['id'],
                'name' => $r['name'],
                'color' => $r['color'] ? sprintf('#%06x', $r['color']) : null,
                'assignable' => $r['position'] < $botTop,
            ])
            ->values()
            ->all();
    }

    private function validationMessages(): array
    {
        $max = Guild::MAX_MESSAGE_LENGTH;

        return [
            '*Channel.required' => __('guild.channel_required'),
            '*Msg.required' => __('guild.message_required'),
            '*Msg.max' => __('guild.message_max', ['max' => $max]),
            '*Channel.in' => __('guild.channel_invalid'),
            'autorole.in' => __('guild.role_invalid'),
            'levelupChannel.in' => __('guild.channel_invalid'),
            'streamChannel.in' => __('guild.channel_invalid'),
            'modlogChannel.in' => __('guild.channel_invalid'),
            'starboardChannel.in' => __('guild.channel_invalid'),
            'starboardEmojis.required' => __('starboard.emoji_required'),
            'starboardEmojis.min' => __('starboard.emoji_required'),
            'starboardEmojis.max' => __('starboard.emoji_max', ['max' => Guild::MAX_STARBOARD_EMOJIS]),
            'starboardEmojis.*.*' => __('starboard.emoji_invalid'),
            'starboardThreshold.*' => __('protection.number_range', ['min' => 1, 'max' => 50]),
            'streamRole.in' => __('guild.role_invalid'),
            'liveRole.in' => __('guild.role_invalid'),
            'liveRoleRequired.in' => __('guild.role_invalid'),
            'verifyRole.required' => __('protection.verify_role_required'),
            'verifyRole.in' => __('guild.role_invalid'),
            'verifyChannel.in' => __('guild.channel_invalid'),
            'linkExemptRoles.*' => __('guild.role_invalid'),
            'automodExemptRoles.max' => __('automod.exempt_max', ['max' => AutoMod::MAX_EXEMPT_ROLES]),
            'automodExemptRoles.*' => __('guild.role_invalid'),
            'automodExemptChannels.max' => __('automod.exempt_channels_max', ['max' => AutoMod::MAX_EXEMPT_CHANNELS]),
            'automodExemptChannels.*' => __('guild.channel_invalid'),
            'automodMessage.max' => __('automod.message_max', ['max' => AutoMod::MAX_MESSAGE]),
            'automodMentions.integer' => __('automod.mentions_range', ['min' => AutoMod::MIN_MENTIONS, 'max' => AutoMod::MAX_MENTIONS]),
            'raidJoins.*' => __('protection.number_range', ['min' => 3, 'max' => 100]),
            'raidSeconds.*' => __('protection.number_range', ['min' => 5, 'max' => 300]),
            'raidMinutes.*' => __('protection.number_range', ['min' => 1, 'max' => 1440]),
            'minAccountAge.*' => __('protection.number_range', ['min' => 0, 'max' => 365]),
            'ticketCategory.in' => __('tickets.category_invalid'),
            'ticketLogChannel.in' => __('guild.channel_invalid'),
            'ticketPanelChannel.in' => __('guild.channel_invalid'),
            'ticketLimit.*' => __('protection.number_range', ['min' => 1, 'max' => 10]),
        ];
    }
}
