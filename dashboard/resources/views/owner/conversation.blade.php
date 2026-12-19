<x-layouts.app :title="__('owner.messages_conversation').' · '.__('menu.owner')">
    <div class="space-y-6">
        <a href="{{ route('owner.messages') }}" class="inline-flex items-center gap-1 text-sm text-dc-muted hover:text-dc-header">
            <x-icon name="chevron-left" class="size-4" />{{ __('owner.messages_back') }}
        </a>
        <livewire:owner-conversation :user-id="$userId" />
    </div>
</x-layouts.app>
