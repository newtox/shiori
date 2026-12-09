<livewire:auto-setup :guild-id="$guildId" :guild-name="$guildName" :areas="['tickets']" :compact="true" :key="'auto-setup-tickets'" />

@if ($ticketNotice)
    <p class="rounded-lg border-l-4 border-accent bg-dc-800 px-4 py-3 text-sm" role="status">{{ $ticketNotice }}</p>
@endif

<section id="tickets" class="card scroll-mt-20 space-y-5">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('tickets.title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('tickets.description') }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="ticket-category">{{ __('tickets.category') }}</label>
            <select id="ticket-category" wire:model="ticketCategory" class="input">
                <option value="">{{ __('tickets.choose_category') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                @endforeach
            </select>
            @if ($categories === [] && ! $loadError)
                <p class="mt-2 text-sm text-dc-faint">{{ __('tickets.no_categories') }}</p>
            @endif
            @error('ticketCategory') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="ticket-log">{{ __('tickets.log_channel') }}</label>
            <select id="ticket-log" wire:model="ticketLogChannel" class="input">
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
            @error('ticketLogChannel') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="ticket-panel">{{ __('tickets.panel_channel') }}</label>
            <select id="ticket-panel" wire:model="ticketPanelChannel" class="input">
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
            @error('ticketPanelChannel') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="ticket-limit">{{ __('tickets.limit') }}</label>
            <input id="ticket-limit" type="number" min="1" max="10" wire:model="ticketLimit" class="input">
            @error('ticketLimit') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
    </div>
    <p class="text-sm text-dc-faint">{{ __('tickets.hint') }}</p>
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" wire:click="postTicketPanel" wire:loading.attr="disabled" class="btn-secondary">
            {{ $ticketPanelPosted ? __('protection.post_update') : __('tickets.panel_post') }}
        </button>
        <span class="text-xs text-dc-faint">{{ __('tickets.panel_hint') }}</span>
    </div>
</section>

<section class="card space-y-4">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('tickets.types_title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('tickets.types_description') }}</p>
    </div>
    <livewire:ticket-types :guild-id="$guildId" :roles="$roles" />
</section>
