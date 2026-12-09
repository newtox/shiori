<section id="antiraid" class="card scroll-mt-20">
    <div class="flex items-start gap-4">
        <div class="flex-1">
            <h2 class="text-lg font-semibold text-dc-header">{{ __('protection.raid_title') }}</h2>
            <p class="text-sm text-dc-muted">{{ __('protection.raid_description') }}</p>
        </div>
        <label class="relative mt-1 inline-flex shrink-0 cursor-pointer items-center">
            <input type="checkbox" wire:model="raidEnabled" class="peer sr-only">
            <span class="h-6 w-10 rounded-full bg-dc-400 transition-colors peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent-fg peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-dc-800"></span>
            <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></span>
            <span class="sr-only">{{ __('guild.enable', ['name' => __('protection.raid_title')]) }}</span>
        </label>
    </div>

    <div x-show="$wire.raidEnabled" x-collapse.duration.200ms class="mt-6 space-y-4">
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="label" for="raid-joins">{{ __('protection.raid_joins') }}</label>
                <input id="raid-joins" type="number" min="3" max="100" wire:model="raidJoins" class="input">
                @error('raidJoins') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="raid-seconds">{{ __('protection.raid_seconds') }}</label>
                <input id="raid-seconds" type="number" min="5" max="300" wire:model="raidSeconds" class="input">
                @error('raidSeconds') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="raid-minutes">{{ __('protection.raid_minutes') }}</label>
                <input id="raid-minutes" type="number" min="1" max="1440" wire:model="raidMinutes" class="input">
                @error('raidMinutes') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="flex items-start gap-3 rounded-lg bg-dc-900 p-3">
                <input type="checkbox" wire:model="raidLevel" class="mt-1 accent-[var(--color-accent)]">
                <span>
                    <span class="block text-sm font-medium text-dc-header">{{ __('protection.raid_level') }}</span>
                    <span class="block text-xs text-dc-muted">{{ __('protection.raid_level_hint') }}</span>
                </span>
            </label>
            <label class="flex items-start gap-3 rounded-lg bg-dc-900 p-3">
                <input type="checkbox" wire:model="raidKick" class="mt-1 accent-[var(--color-accent)]">
                <span>
                    <span class="block text-sm font-medium text-dc-header">{{ __('protection.raid_kick') }}</span>
                    <span class="block text-xs text-dc-muted">{{ __('protection.raid_kick_hint') }}</span>
                </span>
            </label>
        </div>
        <p class="text-sm text-dc-faint">{{ __('protection.raid_hint') }}</p>
    </div>

    <div class="mt-6 max-w-md border-t border-white/5 pt-5">
        <label class="label" for="min-age">{{ __('protection.min_age') }}</label>
        <input id="min-age" type="number" min="0" max="365" wire:model="minAccountAge" class="input">
        @error('minAccountAge') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        <p class="mt-2 text-sm text-dc-faint">{{ __('protection.min_age_hint') }}</p>
    </div>
</section>
