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

trait TicketSettings
{
    public ?string $ticketCategory = null;

    public ?string $ticketLogChannel = null;

    public int $ticketLimit = 1;

    public ?string $ticketPanelChannel = null;

    #[Locked]
    public bool $ticketPanelPosted = false;

    public ?string $ticketNotice = null;

    protected function loadTicketSettings(Guild $row): void
    {
        $this->ticketCategory = $row->ticket_category;
        $this->ticketLogChannel = $row->ticket_log_channel;
        $this->ticketLimit = (int) $row->ticket_limit;
        $this->ticketPanelChannel = $row->ticket_panel_channel;
        $this->ticketPanelPosted = $row->ticket_panel_message_id !== null;
    }

    protected function ticketSettingsRules(array $channelIds, array $categoryIds, array $roleIds, array $mentionableRoleIds): array
    {
        return [
            'tickets' => [
                'ticketCategory' => ['nullable', Rule::in($categoryIds)],
                'ticketLogChannel' => ['nullable', Rule::in($channelIds)],
                'ticketPanelChannel' => ['nullable', Rule::in($channelIds)],
                'ticketLimit' => ['required', 'integer', 'min:1', 'max:10'],
            ],
        ];
    }

    protected function ticketSettingsFields(string $section): ?array
    {
        return match ($section) {
            'tickets' => [
                'ticket_category' => $this->ticketCategory ?: null,
                'ticket_log_channel' => $this->ticketLogChannel ?: null,
                'ticket_limit' => $this->ticketLimit,
                'ticket_panel_channel' => $this->ticketPanelChannel ?: null,
            ],
            default => null,
        };
    }

    public function postTicketPanel(SetupMessages $messages): void
    {
        abort_if(app(GuildAccess::class)->find(Auth::user(), $this->guildId) === null, 403);

        $this->save();

        $row = Guild::forDiscordId($this->guildId);
        $missing = match (true) {
            ! $row->ticket_category => 'panel_needs_category',
            ! $row->ticket_panel_channel => 'panel_needs_channel',
            $messages->ticketTypes($this->guildId)->isEmpty() => 'panel_needs_type',
            default => null,
        };
        if ($missing) {
            $this->ticketNotice = __('tickets.'.$missing);

            return;
        }

        try {
            $messages->postTicketPanel($row);
        } catch (RequestException $e) {
            Log::warning('Posting the ticket panel failed', ['guild' => $this->guildId, 'status' => $e->response->status()]);
            $this->ticketNotice = __('protection.post_failed');

            return;
        }

        $this->ticketPanelPosted = true;
        $this->ticketNotice = __('tickets.panel_done');
    }
}
