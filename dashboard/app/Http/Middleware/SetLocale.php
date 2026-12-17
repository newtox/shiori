<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        app()->setLocale($this->resolve($request));

        return $next($request);
    }

    /**
     * Picks the dashboard language: the user's bot language, then the one chosen in this session,
     * then the browser's preferred language, then the default.
     */
    private function resolve(Request $request): string
    {
        $locales = config('app.locales');

        if ($user = $request->user()) {
            $botLanguage = $user->botSettings()->language;
            $locale = collect($locales)->search(fn ($l) => $l['bot'] === $botLanguage);

            if ($locale !== false) {
                return $locale;
            }
        }

        if (array_key_exists((string) session('locale'), $locales)) {
            return session('locale');
        }

        if ($request->getLanguages() === []) {
            return config('app.locale');
        }

        return $request->getPreferredLanguage(array_keys($locales)) ?? config('app.locale');
    }
}
