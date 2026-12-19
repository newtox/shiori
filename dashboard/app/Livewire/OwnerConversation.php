<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureBotOwner;
use App\Models\OwnerMessage;
use App\Services\GuildMembers;
use App\Services\OwnerMessenger;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class OwnerConversation extends Component
{
    public const SHOWN = 100;

    #[Locked]
    public string $userId;

    public string $text = '';

    public ?string $notice = null;

    public function mount(string $userId): void
    {
        $this->authorizeOwner();
        abort_unless(preg_match('/^\d{15,22}$/', $userId) === 1, 404);
        $this->userId = $userId;
    }

    public function reply(OwnerMessenger $messenger): void
    {
        $this->authorizeOwner();
        $this->notice = null;
        $this->validate(
            ['text' => ['required', 'string', 'max:'.OwnerMessenger::MAX_LENGTH]],
            ['text.*' => __('owner.messages_text_invalid', ['max' => OwnerMessenger::MAX_LENGTH])],
        );

        if ($messenger->send([$this->userId], $this->text) === []) {
            $this->reset('text');
        } else {
            $this->notice = __('owner.messages_reply_failed');
        }
    }

    /**
     * Shows the latest messages, oldest first. Opening the page, and every refresh while it is open,
     * marks the user's replies as read.
     */
    public function render(GuildMembers $members)
    {
        $this->authorizeOwner();
        OwnerMessage::query()->unread()->where('user_id', $this->userId)->update(['read_at' => now()]);

        return view('livewire.owner-conversation', [
            'user' => $members->user($this->userId)
                ?? [...GuildMembers::userCard(['id' => $this->userId, 'username' => $this->userId]), 'name' => __('owner.users_unknown')],
            'messages' => OwnerMessage::query()->where('user_id', $this->userId)
                ->latest('id')->limit(self::SHOWN)->get()->reverse()->values(),
            'locales' => collect(config('app.locales'))->map(fn (array $l) => $l['name'])->all(),
            'maxLength' => OwnerMessenger::MAX_LENGTH,
        ]);
    }

    private function authorizeOwner(): void
    {
        abort_unless(EnsureBotOwner::check(Auth::id()), 403);
    }
}
