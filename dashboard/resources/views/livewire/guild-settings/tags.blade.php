<section id="tags" class="card scroll-mt-20">
    <div class="flex items-start gap-4">
        <div class="flex-1">
            <h2 class="text-lg font-semibold text-dc-header">{{ __('guild.tags_title') }}</h2>
            <p class="text-sm text-dc-muted">{{ __('guild.tags_description') }}</p>
        </div>
        <label class="relative mt-1 inline-flex cursor-pointer items-center">
            <input type="checkbox" wire:model="tagsEnabled" class="peer sr-only">
            <span class="h-6 w-10 rounded-full bg-dc-400 transition-colors peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent-fg peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-dc-800"></span>
            <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></span>
            <span class="sr-only">{{ __('guild.enable', ['name' => __('guild.tags_title')]) }}</span>
        </label>
    </div>

    <div class="mt-6">
        <h3 class="label">{{ __('guild.blocked_tags') }}</h3>
        @if ($blockedTags->isEmpty())
            <p class="text-sm text-dc-faint">{{ __('guild.no_blocked_tags') }}</p>
        @else
            <ul class="divide-y divide-black/25 rounded-lg bg-dc-900">
                @foreach ($blockedTags as $block)
                    <li wire:key="block-{{ $block->tag_id }}" class="flex items-center gap-3 px-3 py-2">
                        <span class="flex-1 font-mono text-sm text-dc-header">{{ $block->tag->name }}</span>
                        <button type="button" wire:click="unblockTag({{ $block->tag_id }})" class="btn-secondary px-3 py-1">{{ __('guild.unblock') }}</button>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="mt-3 text-sm text-dc-faint">{{ __('guild.block_hint') }}</p>
    </div>
</section>

<section class="card space-y-4">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('guild.server_tags_title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('guild.server_tags_description') }}</p>
    </div>
    <livewire:server-tags :guild-id="$guildId" :key="'server-tags'" />
</section>
