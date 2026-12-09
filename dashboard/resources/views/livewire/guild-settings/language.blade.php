<section id="language" class="card scroll-mt-20">
    <h2 class="text-lg font-semibold text-dc-header">{{ __('guild.language_title') }}</h2>
    <p class="mb-5 text-sm text-dc-muted">{{ __('guild.language_description') }}</p>

    <label class="label" for="language-select">{{ __('guild.language_label') }}</label>
    <select id="language-select" wire:model="language" class="input max-w-md">
        @foreach (config('app.locales') as $locale)
            <option value="{{ $locale['bot'] }}">{{ $locale['name'] }}</option>
        @endforeach
    </select>
    @error('language') <p class="mt-2 text-sm text-dc-red">{{ $message }}</p> @enderror
    <p class="mt-3 text-sm text-dc-faint">{{ __('guild.language_messages_hint') }}</p>
    @if ($languageNotice)
        <div role="status" class="mt-4 rounded-lg border-l-4 border-accent bg-dc-900 px-4 py-3 text-sm">{{ $languageNotice }}</div>
    @endif
</section>
