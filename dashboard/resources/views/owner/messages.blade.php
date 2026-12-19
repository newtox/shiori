<x-layouts.app :title="__('owner.messages_title').' · '.__('menu.owner')">
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-dc-header">{{ __('owner.messages_title') }}</h1>
            <p class="mt-1 text-dc-muted">{{ __('owner.messages_description') }}</p>
        </div>
        <livewire:owner-messages :to="request()->query('to')" />
    </div>
</x-layouts.app>
