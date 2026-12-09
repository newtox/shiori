<section id="live-role" class="card scroll-mt-20">
    <h2 class="text-lg font-semibold text-dc-header">{{ __('streams.live_role_title') }}</h2>
    <p class="mb-5 text-sm text-dc-muted">{{ __('streams.live_role_description') }}</p>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="live-role">{{ __('guild.role') }}</label>
            <select id="live-role" wire:model="liveRole" class="input">
                <option value="">{{ __('streams.no_live_role') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role['id'] }}" @disabled(! $role['assignable'])>
                        {{ $role['name'] }}{{ $role['assignable'] ? '' : ' ('.__('guild.above_bot').')' }}
                    </option>
                @endforeach
            </select>
            @error('liveRole') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div x-show="$wire.liveRole">
            <label class="label" for="live-role-required">{{ __('streams.live_role_required') }}</label>
            <select id="live-role-required" wire:model="liveRoleRequired" class="input">
                <option value="">{{ __('streams.everyone') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role['id'] }}">{{ $role['name'] }}</option>
                @endforeach
            </select>
            @error('liveRoleRequired') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
    </div>
    <p class="mt-3 text-sm text-dc-faint">{{ __('streams.live_role_hint') }}</p>
</section>
