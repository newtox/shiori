<?php

namespace App\Services;

use App\Models\BotUser;
use App\Models\OwnerMessage;
use App\Support\Accent;
use Illuminate\Support\Str;
use Throwable;

class OwnerMessenger
{
    public const MAX_RECIPIENTS = 25;

    // The original goes into embed fields next to the translation, and a whole embed may hold
    // 6000 characters. 2000 leaves enough room for translations that come out longer.
    public const MAX_LENGTH = 2000;

    public const REPLY_BUTTON = 'owner_reply';

    public const ANSWER_PREFIX = 'owner_answer:';

    public function __construct(private Discord $discord, private Translator $translator) {}

    /**
     * Sends the text to every user as a direct message from Shiori and saves it in the conversation.
     * If the user's bot language differs from the text, the translation comes first and the original below it.
     * The message has a button to reply.
     *
     * @param  list<string>  $userIds
     * @param  string  $text
     * @return list<string> The IDs the message couldn't be delivered to, e.g. because their DMs are closed.
     */
    public function send(array $userIds, string $text): array
    {
        $text = trim($text);
        $failed = [];
        foreach ($userIds as $userId) {
            $locale = $this->locale($userId);
            $translation = $this->translator->translate($text, $locale);
            try {
                $this->discord->sendDirectMessage($userId, $this->userPayload($text, $translation, $locale, $this->color($userId)));
                $delivered = true;
            } catch (Throwable) {
                $failed[] = $userId;
                $delivered = false;
            }
            OwnerMessage::create([
                'user_id' => $userId,
                'from_owner' => true,
                'content' => $text,
                'translation' => $translation,
                'translation_locale' => $translation === null ? null : $locale,
                'delivered' => $delivered,
            ]);
        }

        return $failed;
    }

    /**
     * Saves a user's reply and forwards it to the owner as a direct message, translated into the owner's
     * bot language, with a button to answer and a link to the conversation in the dashboard.
     * The reply is kept even if the owner can't be reached, so it still shows up in the dashboard.
     * A failed forward is logged.
     */
    public function receive(string $userId, string $userName, string $text): OwnerMessage
    {
        $text = trim($text);
        $locale = $this->locale((string) config('shiori.owner_id'));
        $translation = $this->translator->translate($text, $locale);

        $message = OwnerMessage::create([
            'user_id' => $userId,
            'from_owner' => false,
            'content' => $text,
            'translation' => $translation,
            'translation_locale' => $translation === null ? null : $locale,
        ]);

        $ownerId = (string) config('shiori.owner_id');
        rescue(fn () => $this->discord->sendDirectMessage(
            $ownerId,
            $this->ownerPayload($userId, $userName, $text, $translation, $locale, $this->color($ownerId)),
        ));

        return $message;
    }

    /** Users may only reply once the owner has written to them. */
    public function hasConversation(string $userId): bool
    {
        return OwnerMessage::query()->where('user_id', $userId)->where('from_owner', true)->exists();
    }

    /**
     * Builds the message a user gets, as the Discord API expects it.
     *
     * @param  string  $text
     * @param  string|null  $translation  The text in the user's language, null to show only the original.
     * @param  string  $locale  Dashboard locale of the user's bot language, e.g. de or zh_TW.
     * @param  int  $color  Embed color, see color().
     * @return array<string, mixed>
     */
    public function userPayload(string $text, ?string $translation, string $locale, int $color): array
    {
        $buttons = [['type' => 2, 'style' => 1, 'custom_id' => self::REPLY_BUTTON, 'label' => __('owner.message_dm_reply', [], $locale), 'emoji' => ['name' => '✏️']]];
        $invite = config('shiori.support_invite');
        if ($invite) {
            $buttons[] = ['type' => 2, 'style' => 5, 'url' => $invite, 'label' => __('info.support_server', [], $locale)];
        }

        return [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [$this->embed(__('owner.message_dm_title', [], $locale), $text, $translation, $locale, $color)],
            'components' => [['type' => 1, 'components' => $buttons]],
        ];
    }

    /**
     * Builds the message the owner gets for a reply, as the Discord API expects it.
     *
     * @param  string  $userId
     * @param  string  $userName
     * @param  string  $text
     * @param  string|null  $translation  The reply in the owner's language, null to show only the original.
     * @param  string  $locale  Dashboard locale of the owner's bot language.
     * @param  int  $color  Embed color, see color().
     * @return array<string, mixed>
     */
    public function ownerPayload(string $userId, string $userName, string $text, ?string $translation, string $locale, int $color): array
    {
        return [
            'allowed_mentions' => ['parse' => []],
            'embeds' => [$this->embed(__('owner.message_reply_title', ['name' => $userName], $locale), $text, $translation, $locale, $color)],
            'components' => [['type' => 1, 'components' => [
                ['type' => 2, 'style' => 1, 'custom_id' => self::ANSWER_PREFIX.$userId, 'label' => __('owner.message_dm_reply', [], $locale), 'emoji' => ['name' => '✏️']],
                ['type' => 2, 'style' => 5, 'url' => route('owner.messages.show', $userId), 'label' => __('owner.message_reply_open', [], $locale)],
            ]]],
        ];
    }

    /**
     * Builds an embed that shows the translation, with the original below it in fields.
     * Without a translation it shows only the original.
     *
     * @return array<string, mixed>
     */
    private function embed(string $title, string $text, ?string $translation, string $locale, int $color): array
    {
        $embed = [
            'color' => $color,
            'title' => Str::limit($title, 250),
            // An embed may hold 6000 characters in total, the original in the fields takes up to 2000 of them.
            'description' => Str::limit($translation ?? $text, 3600),
        ];
        if ($translation !== null) {
            $chunks = self::chunks($text, 1024);
            $embed['fields'] = array_map(fn (string $chunk, int $i) => [
                'name' => $i === 0 ? __('owner.message_dm_original', [], $locale) : "\u{200B}",
                'value' => $chunk,
            ], $chunks, array_keys($chunks));
            $embed['footer'] = ['text' => __('owner.message_dm_translated', [], $locale)];
        }

        return $embed;
    }

    /**
     * Splits the text into pieces of at most $size characters, preferably at line breaks or spaces.
     *
     * @return list<string>
     */
    private static function chunks(string $text, int $size): array
    {
        $chunks = [];
        while (mb_strlen($text) > $size) {
            $piece = mb_substr($text, 0, $size);
            $cut = max((int) mb_strrpos($piece, "\n"), (int) mb_strrpos($piece, ' '));
            // Only break at a space if that doesn't leave a tiny piece.
            $cut = $cut > $size / 2 ? $cut : $size;
            $chunks[] = rtrim(mb_substr($text, 0, $cut));
            $text = ltrim(mb_substr($text, $cut));
        }
        $chunks[] = $text;

        return $chunks;
    }

    /**
     * Returns the reader's color from /color, like the bot's other embeds for them.
     * Shiori's green for users who never used the bot.
     */
    private function color(string $userId): int
    {
        $color = BotUser::query()->whereKey($userId)->value('color');

        return (int) hexdec(ltrim(Accent::normalize((string) ($color ?? Accent::DEFAULT)), '#'));
    }

    /**
     * Returns the dashboard locale that matches the user's bot language.
     * English if they never picked one.
     */
    public function locale(string $userId): string
    {
        $language = BotUser::query()->whereKey($userId)->value('language');
        $locale = collect(config('app.locales'))->search(fn (array $l) => $l['bot'] === $language);

        return $locale === false ? 'en' : $locale;
    }
}
