<section id="streams" class="card scroll-mt-20 space-y-5">
    <div>
        <h2 class="text-lg font-semibold text-dc-header">{{ __('streams.title') }}</h2>
        <p class="text-sm text-dc-muted">{{ __('streams.description') }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="label" for="stream-channel">{{ __('guild.channel') }}</label>
            <select id="stream-channel" wire:model="streamChannel" class="input">
                <option value="">{{ __('streams.no_channel') }}</option>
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
            @error('streamChannel') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="stream-role">{{ __('streams.ping_role') }}</label>
            <select id="stream-role" wire:model="streamRole" class="input">
                <option value="">{{ __('streams.no_ping') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role['id'] }}">@ {{ $role['name'] }}</option>
                @endforeach
            </select>
            @error('streamRole') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        </div>
    </div>

    <div>
        <label class="label" for="stream-end">{{ __('streams.end_action') }}</label>
        <select id="stream-end" wire:model="streamEndAction" class="input max-w-md">
            <option value="keep">{{ __('streams.end_keep') }}</option>
            <option value="edit">{{ __('streams.end_edit') }}</option>
            <option value="delete">{{ __('streams.end_delete') }}</option>
        </select>
        @error('streamEndAction') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
        <p class="mt-2 text-sm text-dc-faint">{{ __('streams.end_server_hint') }}</p>
    </div>

    <div x-data="{ target: 'streamMsg' }" class="space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="stream-msg">{{ __('streams.live_message') }}</label>
                <textarea id="stream-msg" x-ref="streamMsg" x-on:focus="target = 'streamMsg'" wire:model="streamMsg" rows="2" placeholder="{{ \App\Models\Guild::DEFAULT_STREAM_MESSAGE }}"
                          class="input resize-y font-mono text-sm"></textarea>
                @error('streamMsg') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="stream-video-msg">{{ __('streams.video_message') }}</label>
                <textarea id="stream-video-msg" x-ref="streamVideoMsg" x-on:focus="target = 'streamVideoMsg'" wire:model="streamVideoMsg" rows="2" placeholder="{{ \App\Models\Guild::DEFAULT_VIDEO_MESSAGE }}"
                          class="input resize-y font-mono text-sm"></textarea>
                @error('streamVideoMsg') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach (\App\Models\Guild::STREAM_PLACEHOLDERS as $token => $hint)
                <button type="button" title="{{ __($hint) }}" x-on:click="shiori.insertAtCursor($refs[target], '{{ $token }}')"
                        class="rounded-full bg-dc-600 px-3 py-1 font-mono text-xs text-dc-text transition hover:bg-accent hover:text-on-accent">{{ $token }}</button>
            @endforeach
        </div>
    </div>

    <livewire:stream-list :guild-id="$guildId" />
</section>
