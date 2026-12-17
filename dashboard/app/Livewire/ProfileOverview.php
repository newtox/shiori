<?php

namespace App\Livewire;

use App\Models\BotUser;
use App\Models\ShopItem;
use App\Services\Economy;
use App\Support\Level;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use RuntimeException;

class ProfileOverview extends Component
{
    public int $version = 0;

    public array $equipped = [];

    #[Locked]
    public ?string $error = null;

    public function mount(): void
    {
        $this->syncEquipped();
    }

    #[On('profile-changed')]
    public function refreshCard(): void
    {
        $this->syncEquipped();
        $this->version++;
    }

    /**
     * Equips or takes off an item as soon as the user picks it in the profile.
     *
     * @param  mixed  $value  The item ID, or empty to take it off.
     * @param  string  $type  The item type, e.g. background.
     */
    public function updatedEquipped(mixed $value, string $type): void
    {
        $this->error = null;
        if (! in_array($type, ShopItem::TYPES, true)) {
            $this->syncEquipped();

            return;
        }

        $userId = (string) Auth::id();
        $economy = app(Economy::class);

        try {
            if ($value === '' || $value === null) {
                $economy->unequip($userId, $type);
            } else {
                $item = ShopItem::query()->ofType($type)->find((int) $value);
                if (! $item) {
                    throw new RuntimeException('shop.not_available');
                }
                $economy->equip($userId, $item);
            }
        } catch (RuntimeException $e) {
            $this->error = __($e->getMessage());
        }

        $this->syncEquipped();
        $this->version++;
    }

    private function syncEquipped(): void
    {
        $bot = BotUser::forDiscordId((string) Auth::id());
        $this->equipped = collect(ShopItem::TYPES)
            ->mapWithKeys(fn (string $type) => [$type => (string) ($bot->equippedId($type) ?? '')])
            ->all();
    }

    public function render()
    {
        $userId = (string) Auth::id();
        $bot = BotUser::forDiscordId($userId);
        app(Economy::class)->syncPurchases($userId);
        $owned = $bot->exists ? $bot->items()->pluck('backgrounds.id')->all() : [];

        $usable = ShopItem::query()
            ->where(fn ($q) => $q->whereIn('id', $owned)->orWhere(fn ($free) => $free->where('active', true)->where('price', 0)->whereNull('sku_id')))
            ->orderBy('sort')->orderBy('id')
            ->get(['id', 'name', 'type'])
            ->groupBy('type');

        return view('livewire.profile-overview', [
            'cardUrl' => route('card', ['user' => $userId, 'v' => $this->version.'-'.time()]),
            'level' => Level::fromXp((int) $bot->xp),
            'credits' => (int) $bot->credits,
            'commands' => (int) $bot->commands_used,
            'usable' => $usable,
        ]);
    }
}
