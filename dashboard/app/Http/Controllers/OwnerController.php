<?php

namespace App\Http\Controllers;

use App\Models\BlacklistEntry;
use App\Models\BotUser;
use App\Models\OwnerMessage;
use App\Models\PremiumGrant;
use App\Models\ShopItem;
use App\Models\TagReport;
use App\Services\Discord;
use Illuminate\View\View;

class OwnerController extends Controller
{
    public function overview(Discord $discord): View
    {
        $openReports = TagReport::query()->where('resolved', false)->count();
        $activeUsers = BotUser::query()->where('commands_used', '>', 0)->count();
        $shopActive = ShopItem::query()->where('active', true)->count();
        $shopRetired = ShopItem::query()->where('active', false)->count();
        $blockedUsers = BlacklistEntry::query()->whereNotNull('user')->count();
        $blockedGuilds = BlacklistEntry::query()->whereNotNull('guild')->count();
        $premium = PremiumGrant::query()->active()->count();
        $unread = OwnerMessage::query()->unread()->count();

        return view('owner.overview', [
            'stats' => [
                ['label' => __('owner.overview_servers'), 'value' => rescue(fn () => count($discord->botGuildIds()), null, report: false)],
                ['label' => __('owner.overview_users'), 'value' => $activeUsers],
                ['label' => __('owner.overview_commands'), 'value' => (int) BotUser::query()->sum('commands_used')],
                ['label' => __('owner.overview_reports'), 'value' => $openReports, 'route' => 'owner.reports', 'alert' => $openReports > 0],
            ],
            'sections' => [
                [
                    'route' => 'owner.reports',
                    'icon' => 'alert',
                    'title' => __('owner.reports_title'),
                    'description' => __('owner.reports_description'),
                    'badge' => $openReports > 0 ? __('owner.overview_open', ['count' => $openReports]) : __('owner.overview_nothing_open'),
                    'alert' => $openReports > 0,
                ],
                [
                    'route' => 'owner.users',
                    'icon' => 'users',
                    'title' => __('owner.users_page_title'),
                    'description' => __('owner.users_page_description'),
                    'badge' => __('owner.overview_active_users', ['count' => number_format($activeUsers, 0, '', "\u{00A0}")]),
                ],
                [
                    'route' => 'owner.messages',
                    'icon' => 'mail',
                    'title' => __('owner.messages_title'),
                    'description' => __('owner.messages_description'),
                    'badge' => $unread > 0 ? __('owner.messages_unread', ['count' => $unread]) : __('owner.messages_badge'),
                    'alert' => $unread > 0,
                ],
                [
                    'route' => 'owner.backgrounds',
                    'icon' => 'card',
                    'title' => __('owner.backgrounds_title'),
                    'description' => __('owner.backgrounds_description'),
                    'badge' => __('owner.overview_items', ['active' => $shopActive, 'retired' => $shopRetired]),
                ],
                [
                    'route' => 'owner.blacklist',
                    'icon' => 'lock',
                    'title' => __('owner.blacklist_title'),
                    'description' => __('owner.blacklist_description'),
                    'badge' => __('owner.overview_blocked', ['users' => $blockedUsers, 'guilds' => $blockedGuilds]),
                ],
                [
                    'route' => 'owner.premium',
                    'icon' => 'sparkles',
                    'title' => __('owner.premium_title'),
                    'description' => __('owner.premium_description'),
                    'badge' => __('owner.overview_premium', ['count' => $premium]),
                ],
            ],
        ]);
    }
}
