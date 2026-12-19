<x-layouts.app :title="__('admin.messages_title').' · '.__('menu.admin')">
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-dc-header">{{ __('admin.messages_title') }}</h1>
            <p class="mt-1 text-dc-muted">{{ __('admin.messages_description') }}</p>
        </div>
        <livewire:admin-messages :to="request()->query('to')" />
    </div>
</x-layouts.app>
