<?php

namespace App\Livewire\Concerns\GuildSettings;

use App\Models\Guild;
use Illuminate\Validation\Rule;

trait GeneralSettings
{
    public bool $welcomeEnabled = false;

    public ?string $welcomeChannel = null;

    public string $welcomeMsg = '';

    public bool $byeEnabled = false;

    public ?string $byeChannel = null;

    public string $byeMsg = '';

    public ?string $autorole = null;

    public ?string $language = null;

    public ?string $languageNotice = null;

    protected function loadGeneralSettings(Guild $row): void
    {
        $this->welcomeChannel = $row->welcome_channel;
        $this->welcomeMsg = (string) $row->welcome_msg;
        $this->welcomeEnabled = $row->welcome_channel !== null && $row->welcome_msg !== null;
        $this->byeChannel = $row->bye_channel;
        $this->byeMsg = (string) $row->bye_msg;
        $this->byeEnabled = $row->bye_channel !== null && $row->bye_msg !== null;
        $this->autorole = $row->autorole;
        $this->language = $row->language ?? config('app.locales.'.app()->getLocale().'.bot');
    }

    protected function generalSettingsRules(array $channelIds, array $categoryIds, array $roleIds, array $mentionableRoleIds): array
    {
        $max = Guild::MAX_MESSAGE_LENGTH;

        $messageRules = fn (bool $enabled) => $enabled
            ? ['required', 'string', "max:{$max}"]
            : ['nullable', 'string', "max:{$max}"];
        $channelRules = fn (bool $enabled) => $enabled
            ? ['required', Rule::in($channelIds)]
            : ['nullable'];

        return [
            'welcome' => [
                'welcomeChannel' => $channelRules($this->welcomeEnabled),
                'welcomeMsg' => $messageRules($this->welcomeEnabled),
            ],
            'goodbye' => [
                'byeChannel' => $channelRules($this->byeEnabled),
                'byeMsg' => $messageRules($this->byeEnabled),
            ],
            'autorole' => [
                'autorole' => ['nullable', Rule::in($roleIds)],
            ],
            'language' => [
                'language' => ['required', Rule::in(array_column(config('app.locales'), 'bot'))],
            ],
        ];
    }

    protected function generalSettingsFields(string $section): ?array
    {
        return match ($section) {
            'welcome' => [
                'welcome_channel' => $this->welcomeEnabled ? $this->welcomeChannel : null,
                'welcome_msg' => $this->welcomeMsg !== '' ? $this->welcomeMsg : null,
            ],
            'goodbye' => [
                'bye_channel' => $this->byeEnabled ? $this->byeChannel : null,
                'bye_msg' => $this->byeMsg !== '' ? $this->byeMsg : null,
            ],
            'autorole' => [
                'autorole' => $this->autorole ?: null,
            ],
            'language' => [
                'language' => $this->language,
            ],
            default => null,
        };
    }
}
