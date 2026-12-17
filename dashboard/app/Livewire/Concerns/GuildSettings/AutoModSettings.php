<?php

namespace App\Livewire\Concerns\GuildSettings;

use App\Models\Guild;
use App\Services\AutoMod;
use App\Services\GuildAccess;
use App\Services\ScamList;
use App\Support\DomainList;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait AutoModSettings
{
    public bool $linkInvites = false;

    public bool $linkScam = false;

    public bool $linkAllowlistEnabled = false;

    public string $linkAllowlist = '';

    public string $linkBlocklist = '';

    public string $linkAction = 'delete';

    public array $linkExemptRoles = [];

    public string $automodWords = '';

    public int $automodMentions = 0;

    public array $automodExemptRoles = [];

    public string $automodWordsAllow = '';

    public int $automodWordsTimeout = 0;

    public bool $automodMentionRaid = true;

    public int $automodMentionsTimeout = 0;

    public bool $automodSpam = false;

    public array $automodPresets = [];

    public string $automodPresetsAllow = '';

    public string $automodProfileWords = '';

    public string $automodMessage = '';

    public array $automodExemptChannels = [];

    #[Locked]
    public string $templateLanguage = 'en';

    #[Locked]
    public ?string $automodNotice = null;

    public string $scamCheck = '';

    public ?string $scamCheckResult = null;

    /**
     * Fills the form fields of these sections from the saved settings.
     */
    protected function loadAutoModSettings(Guild $row): void
    {
        $this->linkInvites = (bool) $row->link_invites;
        $this->linkScam = (bool) $row->link_scam;
        $this->linkAllowlistEnabled = (bool) $row->link_allowlist_enabled;
        $this->linkAllowlist = (string) $row->link_allowlist;
        $this->linkBlocklist = (string) $row->link_blocklist;
        $this->linkAction = $row->link_action ?: 'delete';
        $this->linkExemptRoles = array_values(array_filter(explode(',', (string) $row->link_exempt_roles)));
        $this->automodWords = implode("\n", AutoMod::words($row->automod_words));
        $this->automodMentions = (int) $row->automod_mentions;
        $this->automodExemptRoles = AutoMod::ids($row->automod_exempt_roles);
        $this->automodWordsAllow = implode("\n", AutoMod::words($row->automod_words_allow));
        $this->automodWordsTimeout = (int) $row->automod_words_timeout;
        $this->automodMentionRaid = (bool) $row->automod_mention_raid;
        $this->automodMentionsTimeout = (int) $row->automod_mentions_timeout;
        $this->automodSpam = (bool) $row->automod_spam;
        $this->automodPresets = AutoMod::ids($row->automod_presets);
        $this->automodPresetsAllow = implode("\n", AutoMod::words($row->automod_presets_allow));
        $this->automodProfileWords = implode("\n", AutoMod::words($row->automod_profile_words));
        $this->automodMessage = (string) $row->automod_message;
        $this->automodExemptChannels = AutoMod::ids($row->automod_exempt_channels);
        $this->templateLanguage = $row->messageLocale();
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
    protected function autoModSettingsRules(array $channelIds, array $categoryIds, array $roleIds, array $mentionableRoleIds): array
    {
        return [
            'links' => [
                'linkAllowlist' => ['nullable', 'string', 'max:4000', $this->domainRule()],
                'linkBlocklist' => ['nullable', 'string', 'max:4000', $this->domainRule()],
                'linkAction' => ['required', Rule::in(Guild::LINK_ACTIONS)],
                'linkExemptRoles' => ['array', 'max:25'],
                'linkExemptRoles.*' => [Rule::in($mentionableRoleIds)],
            ],
            'automod' => [
                'automodWords' => ['nullable', 'string', 'max:20000', function (string $attribute, mixed $value, \Closure $fail) {
                    $words = AutoMod::words($value);
                    if (count($words) > AutoMod::MAX_KEYWORDS) {
                        $fail(__('automod.words_too_many', ['max' => AutoMod::MAX_KEYWORDS]));
                    }
                    $long = array_filter($words, fn (string $word) => mb_strlen($word) > AutoMod::MAX_KEYWORD_LENGTH);
                    if ($long !== []) {
                        $fail(__('automod.words_too_long', ['max' => AutoMod::MAX_KEYWORD_LENGTH, 'words' => implode(', ', array_slice($long, 0, 3))]));
                    }
                }],
                'automodMentions' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) {
                    if ((int) $value !== 0 && ((int) $value < AutoMod::MIN_MENTIONS || (int) $value > AutoMod::MAX_MENTIONS)) {
                        $fail(__('automod.mentions_range', ['min' => AutoMod::MIN_MENTIONS, 'max' => AutoMod::MAX_MENTIONS]));
                    }
                }],
                'automodExemptRoles' => ['array', 'max:'.AutoMod::MAX_EXEMPT_ROLES],
                'automodExemptRoles.*' => [Rule::in($mentionableRoleIds)],
                'automodWordsAllow' => ['nullable', 'string', 'max:20000', $this->keywordRule(AutoMod::MAX_ALLOWED)],
                'automodWordsTimeout' => ['required', 'integer', Rule::in(AutoMod::TIMEOUTS)],
                'automodMentionsTimeout' => ['required', 'integer', Rule::in(AutoMod::TIMEOUTS)],
                'automodPresets' => ['array'],
                'automodPresets.*' => [Rule::in(array_map('strval', AutoMod::PRESETS))],
                'automodPresetsAllow' => ['nullable', 'string', 'max:60000', $this->keywordRule(AutoMod::MAX_PRESET_ALLOWED)],
                'automodProfileWords' => ['nullable', 'string', 'max:60000', $this->keywordRule(AutoMod::MAX_KEYWORDS)],
                'automodMessage' => ['nullable', 'string', 'max:'.AutoMod::MAX_MESSAGE],
                'automodExemptChannels' => ['array', 'max:'.AutoMod::MAX_EXEMPT_CHANNELS],
                'automodExemptChannels.*' => [Rule::in($channelIds)],
            ],
        ];
    }

    /**
     * Turns the form fields of a section into the database columns to save.
     * Returns null if the section doesn't belong to these settings, so the next group is asked.
     *
     * @return array<string, mixed>|null
     */
    protected function autoModSettingsFields(string $section): ?array
    {
        return match ($section) {
            'links' => [
                'link_invites' => $this->linkInvites,
                'link_scam' => $this->linkScam,
                'link_allowlist_enabled' => $this->linkAllowlistEnabled,
                'link_allowlist' => DomainList::serialize($this->linkAllowlist),
                'link_blocklist' => DomainList::serialize($this->linkBlocklist),
                'link_action' => $this->linkAction,
                'link_exempt_roles' => $this->linkExemptRoles === [] ? null : implode(',', array_unique($this->linkExemptRoles)),
            ],
            'automod' => [
                'automod_words' => ($words = AutoMod::words($this->automodWords)) === [] ? null : implode("\n", $words),
                'automod_mentions' => $this->automodMentions ?: null,
                'automod_exempt_roles' => $this->automodExemptRoles === [] ? null : implode(',', array_unique($this->automodExemptRoles)),
                'automod_words_allow' => ($allow = AutoMod::words($this->automodWordsAllow)) === [] ? null : implode("\n", $allow),
                'automod_words_timeout' => $this->automodWordsTimeout ?: null,
                'automod_mention_raid' => $this->automodMentionRaid,
                'automod_mentions_timeout' => $this->automodMentionsTimeout ?: null,
                'automod_spam' => $this->automodSpam,
                'automod_presets' => $this->automodPresets === [] ? null : implode(',', array_values(array_intersect(array_map('strval', AutoMod::PRESETS), $this->automodPresets))),
                'automod_presets_allow' => ($presetAllow = AutoMod::words($this->automodPresetsAllow)) === [] ? null : implode("\n", $presetAllow),
                'automod_profile_words' => ($profile = AutoMod::words($this->automodProfileWords)) === [] ? null : implode("\n", $profile),
                'automod_message' => trim($this->automodMessage) ?: null,
                'automod_exempt_channels' => $this->automodExemptChannels === [] ? null : implode(',', array_unique($this->automodExemptChannels)),
            ],
            default => null,
        };
    }

    /**
     * Checks the domain typed into the scam check field against the scam list and shows the result.
     */
    public function checkScamDomain(ScamList $scamList): void
    {
        $host = DomainList::entries($this->scamCheck)[0] ?? '';
        if ($host === '' || DomainList::invalid($host) !== []) {
            $this->scamCheckResult = __('protection.scam_check_invalid');

            return;
        }

        if ($scamList->count() === 0) {
            $this->scamCheckResult = __('protection.scam_check_unavailable');

            return;
        }

        $match = $scamList->listed($host);
        $this->scamCheckResult = $match
            ? __('protection.scam_check_listed', ['domain' => $match])
            : __('protection.scam_check_clean', ['domain' => $host]);
    }

    /**
     * Takes over an AutoMod rule of another bot or admin that blocks a setting, then syncs the rules again.
     *
     * @param  string  $key  A key of AutoMod::RULES.
     * @param  AutoMod  $autoMod
     */
    public function adoptRule(string $key, AutoMod $autoMod): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        $row = Guild::forDiscordId($this->guildId);
        try {
            $adopted = $autoMod->adopt($row, $key);
        } catch (RequestException) {
            $adopted = false;
        }

        $this->automodNotice = null;
        if (! $adopted) {
            $this->automodNotice = __('automod.adopt_failed');
        } elseif (($failed = $autoMod->sync($row)) !== []) {
            $this->automodNotice = __('automod.failed_other', ['rules' => implode(', ', array_map(fn (string $key) => __('automod.rule_'.$key), array_keys($failed)))]);
        }

        $this->loadFromDatabase();
        $this->dispatch('saved');
    }

    /**
     * Validation rule for word lists: at most max words, and none longer than Discord allows.
     */
    protected function keywordRule(int $max): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($max) {
            $words = AutoMod::words($value);
            if (count($words) > $max) {
                $fail(__('automod.words_too_many', ['max' => $max]));
            }
            $long = array_filter($words, fn (string $word) => mb_strlen($word) > AutoMod::MAX_KEYWORD_LENGTH);
            if ($long !== []) {
                $fail(__('automod.words_too_long', ['max' => AutoMod::MAX_KEYWORD_LENGTH, 'words' => implode(', ', array_slice($long, 0, 3))]));
            }
        };
    }

    /**
     * Validation rule for domain lists: lists the first entries that aren't valid domains.
     */
    protected function domainRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $invalid = DomainList::invalid((string) $value);
            if ($invalid !== []) {
                $fail(__('protection.domains_invalid', ['domains' => implode(', ', array_slice($invalid, 0, 5))]));
            }
        };
    }
}
