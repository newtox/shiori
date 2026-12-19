<div class="space-y-6" wire:poll.30s>
<form novalidate wire:submit="send" class="card space-y-5">
    @if ($notice)
        <p class="rounded-lg border-l-4 border-accent bg-dc-900 px-4 py-3 text-sm" role="status">{{ $notice }}</p>
    @endif

    <div>
        <label class="label" for="message-search">{{ __('owner.messages_recipients') }}</label>
        <input id="message-search" type="search" wire:model.live.debounce.300ms="search" autocomplete="off"
               placeholder="{{ __('owner.messages_search_placeholder') }}" class="input max-w-md"
               @disabled(count($recipients) >= $max)>
        @error('search') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        @if ($matches !== [])
            <ul class="mt-2 max-w-md divide-y divide-white/5 overflow-hidden rounded-lg bg-dc-900">
                @foreach ($matches as $match)
                    <li wire:key="message-match-{{ $match['id'] }}">
                        <button type="button" wire:click="addRecipient('{{ $match['id'] }}')"
                                class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-dc-700">
                            <span class="flex min-w-0 items-center gap-2.5">
                                <img src="{{ $match['avatar'] }}" alt="" class="size-7 shrink-0 rounded-full" loading="lazy">
                                <span class="truncate">{{ $match['name'] }} <span class="text-dc-faint">{{ '@'.$match['username'] }}</span></span>
                            </span>
                            <x-icon name="plus" class="size-4 shrink-0 text-dc-muted" />
                        </button>
                    </li>
                @endforeach
            </ul>
        @elseif (mb_strlen(trim($search)) >= 2)
            <p class="mt-2 text-sm text-dc-muted">{{ __('owner.messages_no_match') }}</p>
        @endif
        <p class="mt-2 text-xs text-dc-faint">{{ __('owner.messages_search_hint', ['max' => $max]) }}</p>

        @if ($recipients !== [])
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($recipients as $id => $recipient)
                    <span wire:key="recipient-{{ $id }}" class="inline-flex items-center gap-1.5 rounded-full bg-accent/20 py-0.5 pr-1 pl-0.5 text-sm text-dc-header">
                        <img src="{{ $recipient['avatar'] }}" alt="" class="size-6 rounded-full" loading="lazy">
                        <span class="max-w-40 truncate">{{ $recipient['name'] }}</span>
                        <button type="button" wire:click="removeRecipient('{{ $id }}')" class="rounded-full p-0.5 hover:bg-white/10" aria-label="{{ __('owner.messages_remove') }}">
                            <x-icon name="close" class="size-3.5" />
                        </button>
                    </span>
                @endforeach
            </div>
        @endif
        @error('recipients') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="label" for="message-text">{{ __('owner.messages_text') }}</label>
        <textarea id="message-text" wire:model="text" rows="6" maxlength="{{ $maxLength }}"
                  placeholder="{{ __('owner.messages_text_placeholder') }}" class="input resize-y"></textarea>
        @error('text') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        <p class="mt-2 text-xs text-dc-faint">{{ __('owner.messages_text_hint') }}</p>
        @unless ($translates)
            <p class="mt-1 text-xs text-dc-faint">{{ __('owner.messages_translation_off') }}</p>
        @endunless
    </div>

    <div class="flex justify-end">
        <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="send">{{ __('owner.messages_send') }}</button>
    </div>
</form>

<section class="space-y-3">
    <h2 class="text-lg font-semibold text-dc-header">{{ __('owner.messages_conversations') }}</h2>
    @if ($conversations === [])
        <div class="card text-center text-dc-muted">{{ __('owner.messages_conversations_empty') }}</div>
    @else
        <ul class="divide-y divide-black/25 overflow-hidden rounded-xl bg-dc-800">
            @foreach ($conversations as $conversation)
                @php($last = $conversation['last'])
                <li wire:key="conversation-{{ $conversation['user']['id'] }}">
                    <a href="{{ route('owner.messages.show', $conversation['user']['id']) }}" class="flex items-center gap-3 px-4 py-2.5 hover:bg-dc-700">
                        <img src="{{ $conversation['user']['avatar'] }}" alt="" class="size-9 shrink-0 rounded-full" loading="lazy">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium text-dc-header">{{ $conversation['user']['name'] }}</p>
                            <p class="truncate text-sm text-dc-muted">
                                @if ($last->from_owner)<span class="text-dc-faint">{{ __('owner.messages_you') }}:</span>@endif
                                {{ $last->from_owner ? $last->content : ($last->translation ?? $last->content) }}
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <span class="text-xs text-dc-faint">{{ \App\Support\Timezone::format($last->created_at) }}</span>
                            @if ($conversation['unread'] > 0)
                                <span class="rounded-full bg-accent px-2 py-0.5 text-xs font-semibold text-on-accent">{{ __('owner.messages_unread', ['count' => $conversation['unread']]) }}</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
</div>
