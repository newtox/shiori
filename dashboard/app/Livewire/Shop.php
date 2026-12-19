<?php

namespace App\Livewire;

use App\Models\BotUser;
use App\Models\ShopItem;
use App\Services\Economy;
use App\Services\Premium;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

class Shop extends Component
{
    #[Url(except: ShopItem::BACKGROUND)]
    public string $tab = ShopItem::BACKGROUND;

    public array $previews = [];

    #[Locked]
    public ?string $message = null;

    #[Locked]
    public bool $success = false;

    #[Locked]
    public ?int $buyingId = null;

    public function selectTab(string $tab): void
    {
        $this->tab = in_array($tab, ShopItem::TYPES, true) ? $tab : ShopItem::BACKGROUND;
        $this->message = null;
    }

    public function preview(int $id): void
    {
        $item = ShopItem::query()->find($id);
        if ($item && ($item->isAvailable() || BotUser::forDiscordId($this->userId())->items()->whereKey($id)->exists())) {
            $this->previews[$item->type] = $item->id;
        }
    }

    public function startBuy(int $id): void
    {
        $this->buyingId = ShopItem::query()->whereKey($id)->exists() ? $id : null;
        $this->message = null;
    }

    public function cancelBuy(): void
    {
        $this->buyingId = null;
    }

    public function buy(int $id, Economy $economy, bool $equip = true): void
    {
        $this->buyingId = null;
        $this->run(fn () => $economy->buy($this->userId(), ShopItem::findOrFail($id), $equip), $equip ? 'shop.bought' : 'shop.bought_only');
    }

    public function equip(int $id, Economy $economy): void
    {
        $this->run(fn () => $economy->equip($this->userId(), ShopItem::findOrFail($id)), 'shop.equipped');
    }

    public function useDefault(Economy $economy): void
    {
        $this->run(fn () => $economy->unequip($this->userId(), $this->tab), 'shop.equipped_default');
        unset($this->previews[$this->tab]);
    }

    /**
     * Runs a shop action and shows the translated success or error message.
     *
     * @param  callable  $action  Throws a RuntimeException with a translation key if it fails.
     * @param  string  $successKey
     */
    private function run(callable $action, string $successKey): void
    {
        try {
            $action();
            $this->message = __($successKey);
            $this->success = true;
            $this->dispatch('profile-changed');
        } catch (RuntimeException $e) {
            $this->message = __($e->getMessage());
            $this->success = false;
        }
    }

    private function userId(): string
    {
        return (string) Auth::id();
    }

    public function render()
    {
        if (! in_array($this->tab, ShopItem::TYPES, true)) {
            $this->tab = ShopItem::BACKGROUND;
        }

        app(Economy::class)->syncPurchases($this->userId());
        $user = BotUser::forDiscordId($this->userId());
        $owned = $user->exists ? $user->items()->pluck('backgrounds.id')->all() : [];
        $equipped = collect(ShopItem::TYPES)->mapWithKeys(fn (string $type) => [$type => $user->equippedId($type)])->all();

        $visible = fn ($query) => $query->where(fn ($q) => $q->where(fn ($available) => $available->available())->orWhereIn('id', $owned));

        $items = ShopItem::query()->tap($visible)->ofType($this->tab)->orderBy('sort')->orderBy('price')->orderBy('id')->get()->map(fn (ShopItem $item) => [
            'id' => $item->id,
            'name' => $item->name,
            'price' => $item->price,
            'for_money' => $item->forMoney(),
            'store_url' => $item->forMoney() ? Premium::storeUrl($item->sku_id) : null,
            'animated' => $item->animated,
            'url' => $item->url(),
            'owned' => in_array($item->id, $owned, true) || ($item->isFree() && $item->isAvailable()),
            'retired' => ! $item->active,
            'seasonal' => $item->isSeasonal(),
            'in_season' => $item->inSeason(),
            'season_until' => $item->isSeasonal() ? ShopItem::formatSeasonDay($item->season_to) : null,
            'equipped' => $equipped[$this->tab] === $item->id,
        ]);

        $selected = $this->previews[$this->tab] ?? $equipped[$this->tab];

        return view('livewire.shop', [
            'buyingId' => $this->buyingId,
            'items' => $items,
            'counts' => ShopItem::query()->tap($visible)->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'credits' => (int) $user->credits,
            'hasExclusive' => $items->contains('for_money', true),
            'selected' => $selected,
            'previewUrl' => route('card', array_filter([
                'user' => $this->userId(),
                'bg' => $this->previews[ShopItem::BACKGROUND] ?? null,
                'frame' => $this->previews[ShopItem::FRAME] ?? null,
                'bar' => $this->previews[ShopItem::BAR] ?? null,
                'v' => implode('-', array_map('intval', $equipped)),
            ])),
            'hasEquipped' => $equipped[$this->tab] !== null,
        ]);
    }
}
