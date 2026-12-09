<section id="links" class="card scroll-mt-20 space-y-5">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('protection.links_title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('protection.links_description') }}</p>
    </div>
    @if ($automodNotice)
        <p class="rounded-lg border-l-4 border-dc-red bg-dc-900 px-4 py-3 text-sm" role="alert">{{ $automodNotice }}</p>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        <label class="flex items-start gap-3 rounded-lg bg-dc-900 p-3">
                <input type="checkbox" wire:model="linkInvites" class="mt-1 accent-[var(--color-accent)]">
                <span>
                    <span class="block text-sm font-medium text-dc-header">{{ __('protection.links_invites') }}</span>
                    <span class="block text-xs text-dc-muted">{{ __('protection.links_invites_hint') }}</span>
                </span>
            </label>
        <label class="flex items-start gap-3 rounded-lg bg-dc-900 p-3">
                <input type="checkbox" wire:model="linkScam" class="mt-1 accent-[var(--color-accent)]">
                <span>
                    <span class="block text-sm font-medium text-dc-header">{{ __('protection.links_scam') }}</span>
                    <span class="block text-xs text-dc-muted">{{ __('protection.links_scam_hint') }}</span>
                </span>
            </label>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="link-blocklist">{{ __('protection.links_blocklist') }}</label>
            <textarea id="link-blocklist" wire:model="linkBlocklist" rows="4" placeholder="example.com" class="input resize-y font-mono text-sm"></textarea>
            <p class="mt-2 text-xs text-dc-faint">{{ __('automod.blocklist_hint') }}</p>
            @error('linkBlocklist') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="mb-2 flex items-center gap-2 text-sm font-medium text-dc-header" for="link-allowlist">
                <input type="checkbox" wire:model="linkAllowlistEnabled" class="accent-[var(--color-accent)]">
                {{ __('protection.links_allowlist') }}
            </label>
            <textarea id="link-allowlist" wire:model="linkAllowlist" rows="4" placeholder="youtube.com&#10;twitch.tv" class="input resize-y font-mono text-sm"></textarea>
            @error('linkAllowlist') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
    </div>
    <p class="text-sm text-dc-faint">{{ __('protection.links_lists_hint') }}</p>

    <div class="max-w-md">
        <label class="label" for="link-action">{{ __('protection.links_action') }}</label>
        <select id="link-action" wire:model="linkAction" class="input">
            @foreach (\App\Models\Guild::LINK_ACTIONS as $action)
                <option value="{{ $action }}">{{ __('protection.links_action_'.$action) }}</option>
            @endforeach
        </select>
        @error('linkAction') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
    </div>
    <div>
        <h3 class="label">{{ __('protection.links_exempt_roles') }}</h3>
        <div class="flex flex-wrap gap-2">
            @foreach ($roles as $role)
                <label wire:key="exempt-{{ $role['id'] }}" class="cursor-pointer">
                    <input type="checkbox" wire:model="linkExemptRoles" value="{{ $role['id'] }}" class="peer sr-only">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-dc-900 px-3 py-1 text-sm text-dc-muted ring-1 ring-white/10 transition peer-checked:bg-accent/15 peer-checked:text-dc-header peer-checked:ring-accent peer-focus-visible:ring-accent-fg">
                        <span class="size-2 rounded-full" style="background: {{ $role['color'] ?? '#99aab5' }}"></span>{{ $role['name'] }}
                    </span>
                </label>
            @endforeach
        </div>
        @error('linkExemptRoles.*') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        <p class="mt-2 text-sm text-dc-faint">{{ __('protection.links_exempt_hint') }}</p>
    </div>

    <div class="rounded-lg bg-dc-900 p-4">
        <h3 class="text-sm font-semibold text-dc-header">{{ __('protection.scam_title') }}</h3>
        <p class="mt-1 text-sm text-dc-muted">
            {{ __('protection.scam_sources') }}
            @foreach (\App\Services\ScamList::SOURCES as $name => $source)
                <a href="{{ $source['page'] }}" target="_blank" rel="noopener" class="text-dc-link hover:underline">{{ $name }}</a>@if (! $loop->last), @endif
            @endforeach
        </p>
        <form novalidate wire:submit="checkScamDomain" class="mt-3 flex flex-wrap gap-2">
            <input type="text" wire:model="scamCheck" maxlength="200" placeholder="free-nitro.example" class="input min-w-48 flex-1 font-mono text-sm" aria-label="{{ __('protection.scam_check_label') }}">
            <button type="submit" class="btn-secondary" wire:loading.attr="disabled" wire:target="checkScamDomain">{{ __('protection.scam_check_button') }}</button>
        </form>
        @if ($scamCheckResult)
            <p class="mt-2 text-sm text-dc-header" role="status">{{ $scamCheckResult }}</p>
        @endif
    </div>
</section>
