<?php

namespace App\Providers;

use App\Services\Discord;
use App\Services\GuildAccess;
use App\Support\Accent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Discord::class, fn () => new Discord(
            clientId: config('services.discord.client_id'),
            clientSecret: config('services.discord.client_secret'),
            redirectUri: config('services.discord.redirect'),
            botToken: config('services.discord.bot_token'),
        ));

        $this->app->singleton(GuildAccess::class);
    }

    public function boot(): void
    {
        // The bot calls the dashboard by its internal address, and links in the messages it sends
        // on the bot's behalf must still point to the public one.
        if (config('app.url')) {
            URL::forceRootUrl(config('app.url'));
        }

        View::composer(['components.layouts.app', 'home'], function ($view) {
            $view->with([
                'palette' => Accent::forUser(Auth::user()),
                'botAvatar' => app(Discord::class)->botAvatarUrl(),
            ]);
        });
        // Error pages may render while the database or Discord is down, so they fall back instead of failing again.
        View::composer('components.layouts.error', function ($view) {
            $view->with([
                'palette' => rescue(fn () => Accent::forUser(Auth::user()), Accent::palette(Accent::DEFAULT), report: false),
                'botAvatar' => rescue(fn () => app(Discord::class)->botAvatarUrl(), null, report: false),
            ]);
        });
    }
}
