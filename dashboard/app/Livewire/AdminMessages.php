<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureBotOwner;
use App\Models\DashboardUser;
use App\Services\Discord;
use App\Services\GuildMembers;
use App\Services\OwnerMessages;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AdminMessages extends Component
{
    public string $search = '';

    /** @var array<string, array{name: string, avatar: string}> Keyed by user ID. */
    public array $recipients = [];

    public string $text = '';

    public ?string $notice = null;

    /**
     * Opens the form, with one user already added if the page was opened for them.
     *
     * @param  string|null  $to  User ID to start with, set by the button on a user's admin page.
     * @param  Discord  $discord
     */
    public function mount(?string $to, Discord $discord): void
    {
        $this->authorizeOwner();
        if ($to !== null) {
            $this->addRecipient($to, $discord);
        }
    }

    /**
     * Adds the user to the recipients and clears the search.
     * Invalid IDs, users already added and anyone past the limit are ignored.
     * An ID Discord doesn't know shows an error.
     */
    public function addRecipient(string $id, Discord $discord): void
    {
        $this->authorizeOwner();
        $this->search = '';
        if (! preg_match('/^\d{15,22}$/', $id) || isset($this->recipients[$id]) || count($this->recipients) >= OwnerMessages::MAX_RECIPIENTS) {
            return;
        }
        $card = $this->lookup($id, $discord);
        if ($card === null) {
            $this->addError('search', __('admin.messages_unknown_id'));

            return;
        }
        $this->recipients[$id] = ['name' => $card['name'], 'avatar' => $card['avatar']];
    }

    public function removeRecipient(string $id): void
    {
        unset($this->recipients[$id]);
    }

    /**
     * Sends the message to all recipients and reports how many got it.
     * Recipients who couldn't be reached stay selected, and so does the text,
     * so it can be sent again once they opened their DMs.
     */
    public function send(OwnerMessages $messages): void
    {
        $this->authorizeOwner();
        $this->notice = null;
        $this->validate([
            'recipients' => ['required', 'array', 'max:'.OwnerMessages::MAX_RECIPIENTS],
            'text' => ['required', 'string', 'max:'.OwnerMessages::MAX_LENGTH],
        ], [
            'recipients.required' => __('admin.messages_none'),
            'recipients.max' => __('admin.messages_too_many', ['max' => OwnerMessages::MAX_RECIPIENTS]),
            'text.*' => __('admin.messages_text_invalid', ['max' => OwnerMessages::MAX_LENGTH]),
        ]);

        $ids = array_map('strval', array_keys($this->recipients));
        $failed = $messages->send($ids, $this->text);

        $this->notice = __('admin.messages_sent', ['sent' => count($ids) - count($failed), 'total' => count($ids)]);
        if ($failed !== []) {
            $names = implode(', ', array_map(fn (string $id) => $this->recipients[$id]['name'], $failed));
            $this->notice .= ' '.__('admin.messages_failed', ['names' => $names]);
        }

        $this->recipients = array_intersect_key($this->recipients, array_flip($failed));
        if ($failed === []) {
            $this->reset('text');
        }
    }

    public function render(Discord $discord)
    {
        return view('livewire.admin-messages', [
            'matches' => $this->matches($discord),
            'max' => OwnerMessages::MAX_RECIPIENTS,
            'maxLength' => OwnerMessages::MAX_LENGTH,
        ]);
    }

    /**
     * Returns the suggestions for the search field. Names are only known for dashboard users,
     * anyone else is found by pasting their Discord ID, which suggests exactly that user.
     * Users already added aren't suggested again.
     *
     * @return list<array{id: string, name: string, username: string, avatar: string}>
     */
    private function matches(Discord $discord): array
    {
        $search = trim($this->search);
        $exclude = array_map('strval', array_keys($this->recipients));
        if (preg_match('/^\d{15,22}$/', $search)) {
            $card = in_array($search, $exclude, true) ? null : $this->lookup($search, $discord);

            return $card ? [$card] : [];
        }
        if (mb_strlen($search) < 2 || ctype_digit($search)) {
            return [];
        }

        return DashboardUser::search($search, $exclude, 8)
            ->map(fn (DashboardUser $user) => $user->card())
            ->all();
    }

    /**
     * Finds a user by ID, first among dashboard users, then through Discord. Null if Discord doesn't know them.
     *
     * @return array{id: string, name: string, username: string, avatar: string}|null
     */
    private function lookup(string $id, Discord $discord): ?array
    {
        $user = DashboardUser::query()->find($id);
        if ($user) {
            return $user->card();
        }
        $profile = rescue(fn () => $discord->user($id), null, report: false);
        if (! is_array($profile) || ($profile['bot'] ?? false) || ! isset($profile['username'])) {
            return null;
        }

        return GuildMembers::userCard($profile);
    }

    private function authorizeOwner(): void
    {
        abort_unless(EnsureBotOwner::check(Auth::id()), 403);
    }
}
