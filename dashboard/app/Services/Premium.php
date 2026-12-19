<?php

namespace App\Services;

use App\Models\Entitlement;
use App\Models\PremiumGrant;

class Premium
{
    private array $guildCache = [];

    /**
     * Builds the link to Shiori's Discord store page. Returns null if the client ID or the SKU isn't configured.
     */
    public static function storeUrl(?string $sku = null): ?string
    {
        $app = (string) config('services.discord.client_id');
        $sku ??= config('shiori.premium_guild_skus')[0] ?? null;

        return $app !== '' && $sku ? "https://discord.com/application-directory/{$app}/store/{$sku}" : null;
    }

    /**
     * Checks whether a server has Server Premium: listed in the config, granted by the bot owner or subscribed
     * in the Discord store. The result is remembered for the rest of the request.
     */
    public function isGuildPremium(string $guildId): bool
    {
        if (in_array($guildId, config('shiori.premium_guilds'), true)) {
            return true;
        }

        return $this->guildCache[$guildId] ??= PremiumGrant::covers('guild', $guildId)
            || $this->hasGuildSubscription($guildId);
    }

    /**
     * Checks for an active Server Premium subscription from the Discord store.
     */
    private function hasGuildSubscription(string $guildId): bool
    {
        $skus = config('shiori.premium_guild_skus');

        return $skus !== [] && Entitlement::query()
            ->active()
            ->where('guild_id', $guildId)
            ->whereIn('sku_id', $skus)
            ->exists();
    }
}
