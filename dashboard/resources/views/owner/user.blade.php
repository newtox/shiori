<x-layouts.app :title="__('owner.users_title').' · '.__('menu.owner')">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('owner.users') }}" class="inline-flex items-center gap-1 text-sm text-dc-muted hover:text-dc-header">
                <x-icon name="chevron-left" class="size-4" />{{ __('owner.users_back') }}
            </a>
            <a href="{{ route('owner.messages', ['to' => $userId]) }}" class="btn-secondary inline-flex items-center gap-2 px-3 py-1.5">
                <x-icon name="mail" class="size-4" />{{ __('owner.messages_write') }}
            </a>
        </div>
        <livewire:owner-economy :user-id="$userId" />
    </div>
</x-layouts.app>
