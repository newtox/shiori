<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureBotOwner;
use App\Models\DashboardUser;
use App\Models\OwnerMessage;
use App\Services\GuildMembers;
use App\Services\OwnerMessenger;
use App\Services\Translator;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class OwnerMessages extends Component
{
    public const CONVERSATIONS = 50;

    public string $search = '';

    /** @var array<string, array{name: string, avatar: string}> Keyed by user ID. */
    public array $recipients = [];

    public string $text = '';

    public ?string $notice = null;

    /**
     * Opens the form, with one user already added if the page was opened for them.
     *
     * @param  string|null  $to  User ID to start with, set by the button on a user's owner page.
     * @param  GuildMembers  $members
     */
    public function mount(?string $to, GuildMembers $members): void
    {
        $this->authorizeOwner();
        if ($to !== null) {
            $this->addRecipient($to, $members);
        }
    }

    /**
     * Adds the user to the recipients and clears the search.
     * Invalid IDs, users already added and anyone past the limit are ignored.
     * An ID Discord doesn't know shows an error.
     */
    public function addRecipient(string $id, GuildMembers $members): void
    {
        $this->authorizeOwner();
        $this->search = '';
        if (! preg_match('/^\d{15,22}$/', $id) || isset($this->recipients[$id]) || count($this->recipients) >= OwnerMessenger::MAX_RECIPIENTS) {
            return;
        }
        $card = $members->user($id);
        if ($card === null) {
            $this->addError('search', __('owner.messages_unknown_id'));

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
    public function send(OwnerMessenger $messenger): void
    {
        $this->authorizeOwner();
        $this->notice = null;
        $this->validate([
            'recipients' => ['required', 'array', 'max:'.OwnerMessenger::MAX_RECIPIENTS],
            'text' => ['required', 'string', 'max:'.OwnerMessenger::MAX_LENGTH],
        ], [
            'recipients.required' => __('owner.messages_none'),
            'recipients.max' => __('owner.messages_too_many', ['max' => OwnerMessenger::MAX_RECIPIENTS]),
            'text.*' => __('owner.messages_text_invalid', ['max' => OwnerMessenger::MAX_LENGTH]),
        ]);

        $ids = array_map('strval', array_keys($this->recipients));
        $failed = $messenger->send($ids, $this->text);

        $this->notice = __('owner.messages_sent', ['sent' => count($ids) - count($failed), 'total' => count($ids)]);
        if ($failed !== []) {
            $names = implode(', ', array_map(fn (string $id) => $this->recipients[$id]['name'], $failed));
            $this->notice .= ' '.__('owner.messages_failed', ['names' => $names]);
        }

        $this->recipients = array_intersect_key($this->recipients, array_flip($failed));
        if ($failed === []) {
            $this->reset('text');
        }
    }

    public function render(GuildMembers $members, Translator $translator)
    {
        $this->authorizeOwner();

        return view('livewire.owner-messages', [
            'matches' => $this->matches($members),
            'conversations' => $this->conversations($members),
            'translates' => $translator->enabled(),
            'max' => OwnerMessenger::MAX_RECIPIENTS,
            'maxLength' => OwnerMessenger::MAX_LENGTH,
        ]);
    }

    /**
     * Returns the suggestions for the search field. Names are only known for dashboard users,
     * anyone else is found by pasting their Discord ID, which suggests exactly that user.
     * Users already added aren't suggested again.
     *
     * @return list<array{id: string, name: string, username: string, avatar: string}>
     */
    private function matches(GuildMembers $members): array
    {
        $search = trim($this->search);
        $exclude = array_map('strval', array_keys($this->recipients));
        if (preg_match('/^\d{15,22}$/', $search)) {
            $card = in_array($search, $exclude, true) ? null : $members->user($search);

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
     * Returns the latest conversations, newest first, each with the user, their last message
     * and how many of their replies are unread. Users Discord doesn't know anymore are shown by ID.
     *
     * @return list<array{user: array{id: string, name: string, username: string, avatar: string}, last: OwnerMessage, unread: int}>
     */
    private function conversations(GuildMembers $members): array
    {
        $lastIds = OwnerMessage::query()
            ->selectRaw('MAX(id) AS last_id')
            ->groupBy('user_id')
            ->orderByDesc('last_id')
            ->limit(self::CONVERSATIONS)
            ->pluck('last_id');
        $unread = OwnerMessage::query()->unread()
            ->selectRaw('user_id, COUNT(*) AS unread')
            ->groupBy('user_id')
            ->pluck('unread', 'user_id');

        return OwnerMessage::query()->whereIn('id', $lastIds)->orderByDesc('id')->get()
            ->map(fn (OwnerMessage $last) => [
                'user' => $members->user($last->user_id)
                    ?? [...GuildMembers::userCard(['id' => $last->user_id, 'username' => $last->user_id]), 'name' => __('owner.users_unknown')],
                'last' => $last,
                'unread' => (int) ($unread[$last->user_id] ?? 0),
            ])
            ->all();
    }

    private function authorizeOwner(): void
    {
        abort_unless(EnsureBotOwner::check(Auth::id()), 403);
    }
}
