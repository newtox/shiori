<section class="card space-y-5" wire:poll.15s>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <img src="{{ $user['avatar'] }}" alt="" class="size-12 shrink-0 rounded-full">
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-lg font-semibold text-dc-header">{{ $user['name'] }}</h1>
            <div class="font-mono text-xs text-dc-muted">{{ $userId }}</div>
        </div>
        <a href="{{ route('owner.user', $userId) }}" class="btn-secondary inline-flex items-center gap-2 px-3 py-1.5">
            <x-icon name="users" class="size-4" />{{ __('owner.messages_profile') }}
        </a>
    </div>

    @if ($messages->isEmpty())
        <p class="text-sm text-dc-muted">{{ __('owner.messages_conversation_empty') }}</p>
    @else
        <ol class="space-y-3">
            @foreach ($messages as $message)
                <li wire:key="message-{{ $message->id }}" @class(['flex', 'justify-end' => $message->from_owner])>
                    <div @class([
                        'max-w-[85%] space-y-2 rounded-xl px-4 py-2.5 text-sm',
                        'bg-accent/20 text-dc-header' => $message->from_owner,
                        'bg-dc-900 text-dc-text' => ! $message->from_owner,
                    ])>
                        @if ($message->from_owner)
                            <p class="break-words whitespace-pre-line">{{ $message->content }}</p>
                            @if ($message->translation)
                                <details class="text-dc-muted">
                                    <summary class="cursor-pointer text-xs">{{ __('owner.messages_show_translation', ['language' => $locales[$message->translation_locale] ?? $message->translation_locale]) }}</summary>
                                    <p class="mt-1 break-words whitespace-pre-line">{{ $message->translation }}</p>
                                </details>
                            @endif
                        @else
                            <p class="break-words whitespace-pre-line">{{ $message->translation ?? $message->content }}</p>
                            @if ($message->translation)
                                <details class="text-dc-muted">
                                    <summary class="cursor-pointer text-xs">{{ __('owner.messages_show_original') }}</summary>
                                    <p class="mt-1 break-words whitespace-pre-line">{{ $message->content }}</p>
                                </details>
                            @endif
                        @endif
                        <p class="flex flex-wrap justify-end gap-x-2 text-xs text-dc-faint">
                            @unless ($message->delivered)
                                <span class="text-dc-red">{{ __('owner.messages_not_delivered') }}</span>
                            @endunless
                            <span>{{ \App\Support\Timezone::format($message->created_at) }}</span>
                        </p>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($notice)
        <p class="rounded-lg border-l-4 border-dc-red bg-dc-900 px-4 py-3 text-sm" role="status">{{ $notice }}</p>
    @endif

    <form novalidate wire:submit="reply" class="space-y-3 border-t border-white/5 pt-4">
        <label class="label" for="conversation-text">{{ __('owner.messages_reply_label') }}</label>
        <textarea id="conversation-text" wire:model="text" rows="4" maxlength="{{ $maxLength }}"
                  placeholder="{{ __('owner.messages_text_placeholder') }}" class="input resize-y"></textarea>
        @error('text') <p class="text-sm text-dc-red">{{ $message }}</p> @enderror
        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="reply">{{ __('owner.messages_send') }}</button>
        </div>
    </form>
</section>
