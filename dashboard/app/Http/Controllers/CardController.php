<?php

namespace App\Http\Controllers;

use App\Models\BotUser;
use App\Models\ShopItem;
use App\Services\ProfileCard;
use App\Services\ProfileCardData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

use function Illuminate\Support\defer;

class CardController extends Controller
{
    public const CACHE_DIR = 'cards';

    private const PREVIEW_PARAMS = [
        ShopItem::BACKGROUND => 'bg',
        ShopItem::FRAME => 'frame',
        ShopItem::BAR => 'bar',
    ];

    /**
     * Returns the profile card image of a user. The query string can preview shop items and pick
     * the server for level and rank. Animated cards are cached on disk, because they take a while to render.
     */
    public function show(Request $request, string $user, ProfileCardData $data, ProfileCard $card): Response
    {
        // The files are in this container, the scheduler runs in another one and can't delete them.
        if (Cache::add('cards:pruned', true, 3600)) {
            defer(fn () => Artisan::call('cards:prune'));
        }

        $guild = (string) $request->query('guild');
        $guild = preg_match('/^\d{15,22}$/', $guild) === 1 ? $guild : null;

        $previews = [];
        foreach (self::PREVIEW_PARAMS as $type => $param) {
            $value = (string) $request->query($param);
            $item = ctype_digit($value) ? ShopItem::query()->ofType($type)->find((int) $value) : null;
            if ($item && ($item->active || BotUser::forDiscordId($user)->items()->whereKey($item->id)->exists())) {
                $previews[$type] = $item;
            }
        }

        $input = $data->build($user, $guild, $previews);
        $animated = collect([$input['background'], $input['frame'], $input['bar'], $input['avatar_animated'] ?? null])->contains(fn (?array $item) => $item['animated'] ?? false);

        if (! $animated) {
            [$body, $type] = $card->render($input);

            return $this->image($body, $type);
        }

        $key = self::CACHE_DIR.'/'.md5(serialize($input)).'.gif';
        $disk = Storage::disk('local');
        if (! $disk->exists($key)) {
            [$body, $type] = $card->render($input);
            if ($type !== 'image/gif') {
                return $this->image($body, $type);
            }
            $disk->put($key, $body);
        }

        return $this->image($disk->get($key), 'image/gif');
    }

    private function image(string $body, string $type): Response
    {
        return response($body, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=30',
        ]);
    }
}
