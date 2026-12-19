<x-layouts.app :title="__('owner.backgrounds_title').' · '.__('menu.owner')">
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-dc-header">{{ __('owner.title') }}</h1>
            <p class="mt-1 text-dc-muted">{{ __('owner.intro') }}</p>
        </div>
        <livewire:owner-backgrounds />
    </div>
</x-layouts.app>
