<section id="verification" class="card scroll-mt-20">
    <div class="flex items-start gap-4">
        <div class="flex-1">
            <h2 class="text-lg font-semibold text-dc-header">{{ __('protection.verify_title') }}</h2>
            <p class="text-sm text-dc-muted">{{ __('protection.verify_description') }}</p>
        </div>
        <label class="relative mt-1 inline-flex shrink-0 cursor-pointer items-center">
            <input type="checkbox" wire:model="verifyEnabled" class="peer sr-only">
            <span class="h-6 w-10 rounded-full bg-dc-400 transition-colors peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent-fg peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-dc-800"></span>
            <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></span>
            <span class="sr-only">{{ __('guild.enable', ['name' => __('protection.verify_title')]) }}</span>
        </label>
    </div>

    <div x-show="$wire.verifyEnabled" x-collapse.duration.200ms class="mt-6 space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="verify-role">{{ __('protection.verify_role') }}</label>
                <select id="verify-role" wire:model="verifyRole" class="input">
                    <option value="">{{ __('protection.choose_role') }}</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role['id'] }}" @disabled(! $role['assignable'])>
                            {{ $role['name'] }}{{ $role['assignable'] ? '' : ' ('.__('guild.above_bot').')' }}
                        </option>
                    @endforeach
                </select>
                @error('verifyRole') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="verify-channel">{{ __('protection.verify_channel') }}</label>
                <select id="verify-channel" wire:model="verifyChannel" class="input">
                    <option value="">{{ __('protection.no_channel') }}</option>
                    @foreach ($channelGroups as $group)
                        @if ($group['name'])
                            <optgroup label="{{ $group['name'] }}">
                        @endif
                        @foreach ($group['channels'] as $c)
                            <option value="{{ $c['id'] }}"># {{ $c['name'] }}</option>
                        @endforeach
                        @if ($group['name'])
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                @error('verifyChannel') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
        </div>
        <p class="text-sm text-dc-faint">{{ __('protection.verify_hint') }}</p>
        @php($autoroleName = collect($roles)->firstWhere('id', $autorole)['name'] ?? null)
        <p class="rounded-lg border-l-4 border-accent bg-dc-900 px-3 py-2 text-sm">
            {{ $autoroleName ? __('protection.verify_autorole', ['role' => $autoroleName]) : __('protection.verify_no_autorole') }}
            <a href="{{ route('servers.settings', [$guildId, 'autorole']) }}" class="text-dc-link hover:underline">{{ __('protection.verify_autorole_link') }}</a>
        </p>
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="postVerifyMessage" wire:loading.attr="disabled" class="btn-secondary">
                {{ $verifyMessagePosted ? __('protection.post_update') : __('protection.post_message') }}
            </button>
            <span class="text-xs text-dc-faint">{{ __('protection.post_hint') }}</span>
        </div>
        @unless (config('shiori.turnstile.site_key') && config('shiori.turnstile.secret_key'))
            <p class="rounded-lg border-l-4 border-dc-yellow bg-dc-900 px-3 py-2 text-sm">{{ __('protection.turnstile_missing') }}</p>
        @endunless
    </div>
</section>
