<div x-data="{ ctx: @js($previewContext) }" class="space-y-6 pb-32">
    <div class="flex flex-wrap items-center gap-4">
        <div class="flex min-w-0 flex-1 basis-72 items-center gap-4">
            <x-guild-icon :guild="['name' => $guildName, 'icon_url' => $guildIcon]" class="rounded-2xl" size="size-14" />
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-dc-muted">{{ $guildName }}</p>
                <h1 class="truncate text-2xl font-bold text-dc-header">{{ __('menu.section_'.$section) }}</h1>
            </div>
        </div>
        @unless (in_array($section, \App\Livewire\GuildSettings::WITHOUT_DISCORD_DATA, true))
            <x-reload-button action="refreshDiscordData" :label="__('guild.reload')" />
        @endunless
    </div>

    @if ($loadError)
        <div class="rounded-lg border-l-4 border-dc-red bg-dc-800 px-4 py-3 text-sm">{{ $loadError }}</div>
    @endif

    @if ($section === 'welcome')
        @include('livewire.guild-settings.welcome')
    @endif

    @if ($section === 'goodbye')
        @include('livewire.guild-settings.goodbye')
    @endif

    @if ($section === 'autorole')
        @include('livewire.guild-settings.autorole')
    @endif

    @if ($section === 'language')
        @include('livewire.guild-settings.language')
    @endif

    @if ($section === 'botprofile')
        @include('livewire.guild-settings.botprofile')
    @endif

    @if ($section === 'events')
        @include('livewire.guild-settings.events')
    @endif

    @if ($section === 'levels')
        @include('livewire.guild-settings.levels')
    @endif

    @if ($section === 'streams')
        @include('livewire.guild-settings.streams')
    @endif

    @if ($section === 'liverole')
        @include('livewire.guild-settings.liverole')
    @endif

    @if ($section === 'tags')
        @include('livewire.guild-settings.tags')
    @endif

    @if ($section === 'starboard')
        @include('livewire.guild-settings.starboard')
    @endif

    @if ($section === 'moderation')
        @include('livewire.guild-settings.moderation')
    @endif

    @if ($section === 'verification')
    <livewire:auto-setup :guild-id="$guildId" :guild-name="$guildName" :areas="['verification']" :compact="true" :key="'auto-setup-verification'" />
    @endif

    @if (in_array($section, ['verification', 'links', 'raid'], true))

    @if ($protectionNotice)
        <p class="rounded-lg border-l-4 border-accent bg-dc-800 px-4 py-3 text-sm" role="status">{{ $protectionNotice }}</p>
    @endif

    @if ($raidUntil)
        <div class="flex flex-wrap items-center gap-3 rounded-lg border-l-4 border-dc-red bg-dc-800 px-4 py-3">
            <p class="min-w-0 flex-1 basis-56 text-sm text-dc-header">{{ __('protection.raid_active', ['time' => \App\Support\Timezone::format(\Illuminate\Support\Carbon::parse($raidUntil), 'LT')]) }}</p>
            <button type="button" wire:click="endRaid" class="btn px-3 py-1.5 text-dc-red hover:bg-dc-red hover:text-white">{{ __('protection.raid_end') }}</button>
        </div>
    @endif

    @endif

    @if ($section === 'verification')
        @include('livewire.guild-settings.verification')
    @endif

    @if ($section === 'links')
        @include('livewire.guild-settings.links')
    @endif

    @if ($section === 'automod')
        @include('livewire.guild-settings.automod')
    @endif

    @if ($section === 'raid')
        @include('livewire.guild-settings.raid')
    @endif

    @if ($section === 'readonly')
        @include('livewire.guild-settings.readonly')
    @endif

    @if ($section === 'tickets')
        @include('livewire.guild-settings.tickets')
    @endif

    @unless (in_array($section, \App\Livewire\GuildSettings::WITHOUT_RESET, true))
    <div class="flex flex-wrap items-center gap-3 border-t border-white/[0.06] pt-5">
        <p class="min-w-0 flex-1 basis-64 text-sm text-dc-faint">{{ __('data.section_text', ['section' => __('menu.section_'.$section)]) }}@if (__('data.section_extra_'.$section) !== 'data.section_extra_'.$section) {{ __('data.section_extra_'.$section) }}@endif</p>
        <button type="button" wire:click="resetSection" data-confirm="{{ __('data.section_confirm', ['section' => __('menu.section_'.$section)]) }}"
                class="btn text-dc-red ring-1 ring-dc-red/40 hover:bg-dc-red hover:text-white max-sm:w-full">{{ __('data.section_button') }}</button>
    </div>
    @endunless

    <x-unsaved-bar />

    @if ($errors->any())
        <div class="fixed inset-x-0 bottom-24 z-30 px-4 md:left-70">
            <div class="mx-auto max-w-3xl rounded-lg bg-dc-red px-4 py-2 text-sm font-medium text-white shadow-lg">
                {{ __('common.not_saved') }}
            </div>
        </div>
    @endif
</div>
