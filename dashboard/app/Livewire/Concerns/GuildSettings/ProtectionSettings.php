<?php

namespace App\Livewire\Concerns\GuildSettings;

use App\Models\Guild;
use App\Services\GuildAccess;
use App\Services\SetupMessages;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait ProtectionSettings
{
    public ?string $modlogChannel = null;

    public bool $modDm = true;

    public bool $verifyEnabled = false;

    public ?string $verifyRole = null;

    public ?string $verifyChannel = null;

    public bool $raidEnabled = false;

    public int $raidJoins = 10;

    public int $raidSeconds = 10;

    public int $raidMinutes = 10;

    public bool $raidKick = true;

    public bool $raidLevel = true;

    public int $minAccountAge = 0;

    public bool $readonlyThreads = false;

    #[Locked]
    public ?string $readonlyNotice = null;

    #[Locked]
    public ?string $raidUntil = null;

    #[Locked]
    public bool $verifyMessagePosted = false;

    public ?string $protectionNotice = null;

    /**
     * Fills the form fields of these sections from the saved settings.
     */
    protected function loadProtectionSettings(Guild $row): void
    {
        $this->modlogChannel = $row->modlog_channel;
        $this->modDm = $row->exists ? (bool) $row->mod_dm : true;
        $this->verifyEnabled = (bool) $row->verify_enabled;
        $this->verifyRole = $row->verify_role;
        $this->verifyChannel = $row->verify_channel;
        $this->verifyMessagePosted = $row->verify_message_id !== null;
        $this->raidEnabled = (bool) $row->raid_enabled;
        $this->raidJoins = (int) $row->raid_joins;
        $this->raidSeconds = (int) $row->raid_seconds;
        $this->raidMinutes = (int) $row->raid_minutes;
        $this->raidKick = (bool) $row->raid_kick;
        $this->raidLevel = (bool) $row->raid_level;
        $this->minAccountAge = (int) $row->min_account_age;
        $this->readonlyThreads = (bool) $row->readonly_threads;
        $this->raidUntil = $row->raidActive() ? $row->raid_until->toIso8601String() : null;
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
    protected function protectionSettingsRules(array $channelIds, array $categoryIds, array $roleIds, array $mentionableRoleIds): array
    {
        return [
            'moderation' => [
                'modlogChannel' => ['nullable', Rule::in($channelIds)],
            ],
            'verification' => [
                'verifyRole' => $this->verifyEnabled ? ['required', Rule::in($roleIds)] : ['nullable'],
                'verifyChannel' => ['nullable', Rule::in($channelIds)],
            ],
            'raid' => [
                'raidJoins' => ['required', 'integer', 'min:3', 'max:100'],
                'raidSeconds' => ['required', 'integer', 'min:5', 'max:300'],
                'raidMinutes' => ['required', 'integer', 'min:1', 'max:1440'],
                'minAccountAge' => ['required', 'integer', 'min:0', 'max:365'],
            ],
            'readonly' => [],
        ];
    }

    /**
     * Turns the form fields of a section into the database columns to save.
     * Returns null if the section doesn't belong to these settings, so the next group is asked.
     *
     * @return array<string, mixed>|null
     */
    protected function protectionSettingsFields(string $section): ?array
    {
        return match ($section) {
            'moderation' => [
                'modlog_channel' => $this->modlogChannel ?: null,
                'mod_dm' => $this->modDm,
            ],
            'verification' => [
                'verify_enabled' => $this->verifyEnabled,
                'verify_role' => $this->verifyRole ?: null,
                'verify_channel' => $this->verifyChannel ?: null,
            ],
            'raid' => [
                'raid_enabled' => $this->raidEnabled,
                'raid_joins' => $this->raidJoins,
                'raid_seconds' => $this->raidSeconds,
                'raid_minutes' => $this->raidMinutes,
                'raid_kick' => $this->raidKick,
                'raid_level' => $this->raidLevel,
                'min_account_age' => $this->minAccountAge,
            ],
            'readonly' => [
                'readonly_threads' => $this->readonlyThreads,
            ],
            default => null,
        };
    }

    public function postVerifyMessage(SetupMessages $messages): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        $row = Guild::forDiscordId($this->guildId);
        if (! $row->verify_enabled || ! $row->verify_channel) {
            $this->protectionNotice = __('protection.post_needs_settings');

            return;
        }

        try {
            $messages->postVerifyMessage($row, $this->guildName);
        } catch (RequestException $e) {
            Log::warning('Posting the verification message failed', ['guild' => $this->guildId, 'status' => $e->response->status()]);
            $this->protectionNotice = __('protection.post_failed');

            return;
        }

        $this->verifyMessagePosted = true;
        $this->protectionNotice = __('protection.post_done');
    }

    /**
     * Ends the raid mode right away instead of waiting until it runs out.
     */
    public function endRaid(): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        $row = Guild::forDiscordId($this->guildId);
        if ($row->raidActive()) {
            $row->forceFill(['raid_until' => now()])->save();
        }
        $this->raidUntil = null;
        $this->protectionNotice = __('protection.raid_ending');
    }
}
