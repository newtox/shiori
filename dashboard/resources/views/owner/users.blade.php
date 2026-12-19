<x-layouts.app :title="__('owner.users_page_title').' · '.__('menu.owner')">
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-dc-header">{{ __('owner.users_page_title') }}</h1>
            <p class="mt-1 text-dc-muted">{{ __('owner.users_page_description') }}</p>
        </div>
        <livewire:owner-users />
    </div>
</x-layouts.app>
