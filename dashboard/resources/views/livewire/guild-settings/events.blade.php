<section class="card space-y-6">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('events.title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('events.description') }}</p>
    </div>
    <livewire:event-list :guild-id="$guildId" :key="'event-list'" />
</section>
