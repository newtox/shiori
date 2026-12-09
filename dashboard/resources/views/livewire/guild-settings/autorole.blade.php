<section id="autorole" class="card scroll-mt-20">
    <h2 class="text-lg font-semibold text-dc-header">{{ __('guild.autorole_title') }}</h2>
    <p class="mb-5 text-sm text-dc-muted">{{ __('guild.autorole_description') }}</p>

    <label class="label" for="autorole-select">{{ __('guild.role') }}</label>
    <select id="autorole-select" wire:model="autorole" class="input max-w-md">
        <option value="">{{ __('guild.no_autorole') }}</option>
        @foreach ($roles as $role)
            <option value="{{ $role['id'] }}" @disabled(! $role['assignable'])>
                {{ $role['name'] }}{{ $role['assignable'] ? '' : ' ('.__('guild.above_bot').')' }}
            </option>
        @endforeach
    </select>
    @error('autorole') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror

    @if (collect($roles)->contains('assignable', false))
        <p class="mt-3 text-sm text-dc-faint">
            {{ __('guild.autorole_hint') }}
        </p>
    @endif

    @if ($verifyEnabled)
        <p class="mt-3 rounded-lg border-l-4 border-accent bg-dc-900 px-3 py-2 text-sm">{{ __('guild.autorole_after_verify') }}</p>
    @endif
</section>
