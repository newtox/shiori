<?php

namespace App\Livewire\Concerns\GuildSettings;

use App\Models\Guild;
use App\Models\TagGuildBlock;
use App\Services\GuildAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

trait CommunitySettings
{
    public bool $tagsEnabled = true;

    public bool $levelsEnabled = false;

    public bool $levelupEnabled = false;

    public ?string $levelupChannel = null;

    public bool $levelupDm = false;

    public bool $slotsEnabled = true;

    public ?string $streamChannel = null;

    public ?string $streamRole = null;

    public string $streamMsg = '';

    public string $streamVideoMsg = '';

    public string $streamEndAction = 'keep';

    public ?string $liveRole = null;

    public ?string $liveRoleRequired = null;

    public ?string $starboardChannel = null;

    public array $starboardEmojis = [Guild::DEFAULT_STARBOARD_EMOJI];

    public int $starboardThreshold = 3;

    /**
     * Fills the form fields of these sections from the saved settings.
     */
    protected function loadCommunitySettings(Guild $row): void
    {
        $this->tagsEnabled = (bool) $row->tags_enabled;
        $this->levelsEnabled = (bool) $row->levels_enabled;
        $this->levelupEnabled = (bool) $row->levelup_enabled;
        $this->levelupChannel = $row->levelup_channel;
        $this->levelupDm = (bool) $row->levelup_dm;
        $this->slotsEnabled = (bool) $row->slots_enabled;
        $this->streamChannel = $row->stream;
        $this->streamRole = $row->notify;
        $this->streamMsg = (string) $row->stream_msg;
        $this->streamVideoMsg = (string) $row->stream_video_msg;
        $this->streamEndAction = $row->stream_end_action ?: 'keep';
        $this->liveRole = $row->live_role;
        $this->liveRoleRequired = $row->live_role_required;
        $this->starboardChannel = $row->starboard_channel;
        $this->starboardEmojis = $row->starboardEmojis();
        $this->starboardThreshold = (int) $row->starboard_threshold;
    }

    /**
     * Returns the validation rules of these sections, keyed by section.
     * Only IDs from the given lists are accepted, so a deleted or foreign channel or role can't be saved.
     *
     * @param  list<string>  $channelIds  Text channels of the server.
     * @param  list<string>  $categoryIds
     * @param  list<string>  $roleIds  Roles the bot can assign.
     * @param  list<string>  $mentionableRoleIds  All roles of the server.
     * @return array<string, array<string, mixed>>
     */
    protected function communitySettingsRules(array $channelIds, array $categoryIds, array $roleIds, array $mentionableRoleIds): array
    {
        $max = Guild::MAX_MESSAGE_LENGTH;

        return [
            'levels' => [
                'levelupChannel' => ['nullable', Rule::in($channelIds)],
            ],
            'streams' => [
                'streamChannel' => ['nullable', Rule::in($channelIds)],
                'streamRole' => ['nullable', Rule::in($mentionableRoleIds)],
                'streamMsg' => ['nullable', 'string', "max:{$max}"],
                'streamVideoMsg' => ['nullable', 'string', "max:{$max}"],
                'streamEndAction' => ['required', Rule::in(Guild::END_ACTIONS)],
            ],
            'liverole' => [
                'liveRole' => ['nullable', Rule::in($roleIds)],
                'liveRoleRequired' => ['nullable', Rule::in($mentionableRoleIds)],
            ],
            'tags' => [],
            'starboard' => [
                'starboardChannel' => ['nullable', Rule::in($channelIds)],
                'starboardEmojis' => ['required', 'array', 'min:1', 'max:'.Guild::MAX_STARBOARD_EMOJIS],
                'starboardEmojis.*' => ['required', 'string', 'max:80', 'regex:'.self::EMOJI_PATTERN],
                'starboardThreshold' => ['required', 'integer', 'min:1', 'max:50'],
            ],
        ];
    }

    /**
     * Turns the form fields of a section into the database columns to save.
     * Returns null if the section doesn't belong to these settings, so the next group is asked.
     *
     * @return array<string, mixed>|null
     */
    protected function communitySettingsFields(string $section): ?array
    {
        return match ($section) {
            'levels' => [
                'levels_enabled' => $this->levelsEnabled,
                'levelup_enabled' => $this->levelupEnabled,
                'levelup_channel' => $this->levelupChannel ?: null,
                'levelup_dm' => $this->levelupDm,
                'slots_enabled' => $this->slotsEnabled,
            ],
            'streams' => [
                'stream' => $this->streamChannel ?: null,
                'notify' => $this->streamRole ?: null,
                'stream_msg' => $this->streamMsg !== '' ? $this->streamMsg : null,
                'stream_video_msg' => $this->streamVideoMsg !== '' ? $this->streamVideoMsg : null,
                'stream_end_action' => $this->streamEndAction,
            ],
            'liverole' => [
                'live_role' => $this->liveRole ?: null,
                'live_role_required' => $this->liveRole ? ($this->liveRoleRequired ?: null) : null,
            ],
            'tags' => [
                'tags_enabled' => $this->tagsEnabled,
            ],
            'starboard' => [
                'starboard_channel' => $this->starboardChannel ?: null,
                'starboard_emoji' => Guild::serializeStarboardEmojis($this->starboardEmojis),
                'starboard_threshold' => $this->starboardThreshold,
            ],
            default => null,
        };
    }

    public function unblockTag(int $tagId): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        TagGuildBlock::query()->where('guild', $this->guildId)->where('tag_id', $tagId)->delete();
    }
}
