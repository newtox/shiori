@props(['code', 'title', 'text'])

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"
      style="--color-accent: {{ $palette['accent'] }}; --color-on-accent: {{ $palette['on'] }}; --color-accent-fg: {{ $palette['fg'] }};">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="{{ $palette['accent'] }}">
    <title>{{ $code }} · Shiori</title>
    @if ($botAvatar)
        <link rel="icon" type="image/png" href="{{ $botAvatar }}">
    @else
        <link rel="icon" type="image/svg+xml" href="{{ \App\Support\Accent::icon($palette) }}">
    @endif
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh">
    <main class="flex min-h-dvh flex-col items-center justify-center px-4 py-12 text-center">
        <div class="mb-8">
            <x-brand :bot-avatar="$botAvatar" />
        </div>
        <p class="text-7xl font-extrabold tracking-tight text-accent-fg tabular-nums sm:text-8xl">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-bold text-dc-header">{{ $title }}</h1>
        <p class="mt-2 max-w-md text-dc-muted">{{ $text }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ url('/') }}" class="btn-primary">{{ __('errors.home') }}</a>
            <button type="button" onclick="history.length > 1 ? history.back() : location.assign('{{ url('/') }}')" class="btn-secondary">{{ __('errors.back') }}</button>
        </div>
    </main>
</body>
</html>
