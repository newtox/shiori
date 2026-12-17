<?php

namespace App\Services;

use App\Models\Guild;
use App\Models\TicketType;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SetupMessages
{
    public function __construct(private Discord $discord) {}

    /**
     * Returns the server's ticket types in the order they are shown on the panel.
     *
     * @return Collection<int, TicketType>
     */
    public function ticketTypes(string $guildId): Collection
    {
        return TicketType::query()->where('guild', $guildId)->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Posts the ticket panel, or updates it if it was already posted, and saves the message ID.
     */
    public function postTicketPanel(Guild $row): void
    {
        $row->rememberLanguage();
        $messageId = $this->editOrSend($row->ticket_panel_channel, $row->ticket_panel_message_id, $this->ticketPanelPayload($row));
        $row->forceFill(['ticket_panel_message_id' => $messageId])->save();
    }

    /**
     * Posts the verify message, or updates it if it was already posted, and saves the message ID.
     */
    public function postVerifyMessage(Guild $row, string $guildName): void
    {
        $row->rememberLanguage();
        $messageId = $this->editOrSend($row->verify_channel, $row->verify_message_id, $this->verifyPayload($row, $guildName));
        $row->forceFill(['verify_message_id' => $messageId])->save();
    }

    /**
     * Updates the posted ticket panel and verify message after the server language changed.
     * Messages are only edited, never sent again. Returns which ones were updated.
     *
     * @return list<'tickets'|'verification'>
     */
    public function refreshLanguage(Guild $row, string $guildName): array
    {
        $updated = [];
        if ($this->refreshTicketPanel($row)) {
            $updated[] = 'tickets';
        }
        if ($row->verify_channel && $row->verify_message_id
            && $this->editOnly($row->verify_channel, $row->verify_message_id, $this->verifyPayload($row, $guildName))) {
            $updated[] = 'verification';
        }

        return $updated;
    }

    /**
     * Updates the posted ticket panel, e.g. after the ticket types changed. Returns false if there is
     * no panel, no ticket types or the message couldn't be edited.
     */
    public function refreshTicketPanel(Guild $row): bool
    {
        return $row->ticket_panel_channel && $row->ticket_panel_message_id && $this->ticketTypes($row->id)->isNotEmpty()
            && $this->editOnly($row->ticket_panel_channel, $row->ticket_panel_message_id, $this->ticketPanelPayload($row));
    }

    /**
     * Builds the ticket panel: one field and one button per ticket type.
     *
     * @return array<string, mixed>
     */
    private function ticketPanelPayload(Guild $row): array
    {
        $types = $this->ticketTypes($row->id);
        $locale = $row->messageLocale();

        return [
            'embeds' => [[
                'color' => 0x5865F2,
                'title' => __('tickets.panel_title', [], $locale),
                'description' => __('tickets.panel_text', [], $locale),
                'fields' => $types->map(fn (TicketType $type) => [
                    'name' => trim(($type->emoji && ! str_starts_with($type->emoji, '<') ? $type->emoji.' ' : '').$type->name),
                    'value' => Str::limit($type->description ?: "\u{200B}", 1000),
                    'inline' => false,
                ])->all(),
            ]],
            'components' => [[
                'type' => 1,
                'components' => $types->map(fn (TicketType $type) => array_filter([
                    'type' => 2,
                    'style' => 1,
                    'label' => Str::limit($type->name, 80, ''),
                    'custom_id' => 'ticket_open:'.$type->id,
                    'emoji' => $this->buttonEmoji($type->emoji),
                ]))->all(),
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * Builds the verify message with a link button to the verification page.
     *
     * @return array<string, mixed>
     */
    private function verifyPayload(Guild $row, string $guildName): array
    {
        $locale = $row->messageLocale();

        return [
            'embeds' => [[
                'color' => 0x6DBE33,
                'title' => __('protection.message_title', ['server' => $guildName], $locale),
                'description' => __('protection.message_text', [], $locale),
            ]],
            'components' => [[
                'type' => 1,
                'components' => [[
                    'type' => 2,
                    'style' => 5,
                    'label' => __('protection.message_button', [], $locale),
                    'url' => route('verify.show', $row->id),
                ]],
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * Edits a message. Returns false if that failed, e.g. because it was deleted.
     *
     * @param  string  $channelId
     * @param  string  $messageId
     * @param  array<string, mixed>  $payload
     */
    private function editOnly(string $channelId, string $messageId, array $payload): bool
    {
        try {
            $this->discord->editMessage($channelId, $messageId, $payload);

            return true;
        } catch (RequestException) {
            return false;
        }
    }

    /**
     * Edits the message if it still exists, otherwise sends a new one. Returns the message ID.
     *
     * @param  string  $channelId
     * @param  string|null  $messageId
     * @param  array<string, mixed>  $payload
     */
    private function editOrSend(string $channelId, ?string $messageId, array $payload): string
    {
        if ($messageId) {
            try {
                $this->discord->editMessage($channelId, $messageId, $payload);

                return $messageId;
            } catch (RequestException $e) {
                if ($e->response->status() !== 404) {
                    throw $e;
                }
            }
        }

        return (string) $this->discord->sendMessage($channelId, $payload);
    }

    /**
     * Builds the Discord emoji object for a button. Custom emojis (<:name:id>) get an id and a name,
     * unicode emojis only a name.
     *
     * @return array{id?: string, name: string, animated?: bool}|null
     */
    private function buttonEmoji(?string $emoji): ?array
    {
        if (! $emoji) {
            return null;
        }
        if (preg_match('/^<(a?):(\w+):(\d+)>$/', $emoji, $m)) {
            return ['id' => $m[3], 'name' => $m[2], 'animated' => $m[1] === 'a'];
        }

        return ['name' => $emoji];
    }
}
