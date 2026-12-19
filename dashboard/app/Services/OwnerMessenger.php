<?php

namespace App\Services;

use App\Models\BotUser;
use Throwable;

class OwnerMessenger
{
    public const MAX_RECIPIENTS = 25;

    // Embed descriptions may hold up to 4096 characters.
    public const MAX_LENGTH = 4000;

    // Same as the bot's /system message command, so both look alike.
    private const COLOR = 0x5865F2;

    public function __construct(private Discord $discord) {}

    /**
     * Sends the text to every user as a direct message from Shiori.
     * Title and footer are in the language the user picked for the bot.
     *
     * @param  list<string>  $userIds
     * @param  string  $text
     * @return list<string> The IDs the message couldn't be delivered to, e.g. because their DMs are closed.
     */
    public function send(array $userIds, string $text): array
    {
        $failed = [];
        foreach ($userIds as $userId) {
            try {
                $this->discord->sendDirectMessage($userId, $this->payload($text, $this->locale($userId)));
            } catch (Throwable) {
                $failed[] = $userId;
            }
        }

        return $failed;
    }

    /**
     * Builds the direct message as the Discord API expects it.
     * It looks the same as the one the bot's /system message command sends.
     *
     * @param  string  $text
     * @param  string  $locale  Dashboard locale for title, footer and button, e.g. de or zh_TW.
     * @return array<string, mixed>
     */
    public function payload(string $text, string $locale): array
    {
        $payload = [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [[
                'color' => self::COLOR,
                'title' => __('owner.message_dm_title', [], $locale),
                'description' => trim($text),
                'footer' => ['text' => __('owner.message_dm_footer', [], $locale)],
            ]],
        ];

        $invite = config('shiori.support_invite');
        if ($invite) {
            $payload['components'] = [[
                'type' => 1,
                'components' => [['type' => 2, 'style' => 5, 'url' => $invite, 'label' => __('info.support_server', [], $locale)]],
            ]];
        }

        return $payload;
    }

    /**
     * Returns the dashboard locale that matches the user's bot language.
     * English if they never picked one.
     */
    private function locale(string $userId): string
    {
        $language = BotUser::query()->whereKey($userId)->value('language');
        $locale = collect(config('app.locales'))->search(fn (array $l) => $l['bot'] === $language);

        return $locale === false ? 'en' : $locale;
    }
}
