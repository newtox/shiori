<?php

namespace App\Services;

use App\Models\DashboardUser;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;

class DiscordTokens
{
    public function __construct(private readonly Discord $discord) {}

    /**
     * Saves a Discord OAuth token. A missing refresh token keeps the old one.
     *
     * @param  DashboardUser  $user
     * @param  array{access_token: string, refresh_token?: string, expires_in?: int}  $token  As Discord returns it.
     */
    public function store(DashboardUser $user, array $token): void
    {
        $user->forceFill([
            'discord_access_token' => $token['access_token'],
            'discord_refresh_token' => $token['refresh_token'] ?? $user->discord_refresh_token,
            'discord_token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 604800)),
        ])->save();
    }

    /**
     * Returns a valid Discord access token for the user and refreshes it if it expires within an hour.
     * A lock makes sure parallel requests refresh it only once.
     *
     * @throws MissingDiscordToken if the user has to log in again
     */
    public function accessToken(DashboardUser $user): string
    {
        if (! $user->discord_access_token) {
            throw new MissingDiscordToken;
        }

        if ($user->discord_token_expires_at && $user->discord_token_expires_at->greaterThan(now()->addHour())) {
            return $user->discord_access_token;
        }

        return Cache::lock("discord:user:{$user->id}:refresh", 15)->block(10, function () use ($user) {
            $user->refresh();
            if ($user->discord_access_token && $user->discord_token_expires_at?->greaterThan(now()->addHour())) {
                return $user->discord_access_token;
            }

            if (! $user->discord_refresh_token) {
                $this->forget($user);
                throw new MissingDiscordToken;
            }

            try {
                $this->store($user, $this->discord->refreshToken($user->discord_refresh_token));
            } catch (RequestException $e) {
                if ($e->response->clientError()) {
                    $this->forget($user);
                    throw new MissingDiscordToken;
                }
                throw $e;
            }

            return $user->discord_access_token;
        });
    }

    /**
     * Removes the user's Discord tokens, so they have to log in again.
     */
    public function forget(DashboardUser $user): void
    {
        $user->forceFill([
            'discord_access_token' => null,
            'discord_refresh_token' => null,
            'discord_token_expires_at' => null,
        ])->save();
    }
}
