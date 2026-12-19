<?php

namespace App\Services;

use App\Models\BotUser;
use App\Models\CreditTransaction;
use App\Models\Entitlement;
use App\Models\ShopItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Economy
{
    private const DAY = 86400;

    /**
     * Adds credits to a user and logs the transaction.
     * Returns false if a transaction with this reference was already booked,
     * so a webhook that arrives twice doesn't pay out twice.
     *
     * @param  string  $userId
     * @param  int  $amount
     * @param  string  $reason  Shown in the credit history, e.g. vote.
     * @param  string|null  $reference  Unique ID of the payout, e.g. topgg:<user>:<half day>.
     */
    public function addCredits(string $userId, int $amount, string $reason, ?string $reference = null): bool
    {
        try {
            DB::transaction(function () use ($userId, $amount, $reason, $reference) {
                CreditTransaction::create([
                    'user' => $userId,
                    'amount' => $amount,
                    'reason' => $reason,
                    'reference' => $reference,
                ]);

                $user = BotUser::forDiscordId($userId);
                $user->credits = (int) $user->credits + $amount;
                $user->save();
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Buys a shop item with credits and equips it right away unless equip is false.
     *
     * @throws RuntimeException with a translation key if the item can't be bought (not available, out of season, sold for money, already owned, not enough credits)
     */
    public function buy(string $userId, ShopItem $item, bool $equip = true): void
    {
        if (! $item->active) {
            throw new RuntimeException('shop.not_available');
        }

        if (! $item->inSeason()) {
            throw new RuntimeException('shop.out_of_season');
        }

        if ($item->forMoney()) {
            throw new RuntimeException('shop.for_money');
        }

        DB::transaction(function () use ($userId, $item, $equip) {
            $user = BotUser::forDiscordId($userId);
            if (! $user->exists) {
                $user->save();
            }
            $user = BotUser::query()->whereKey($userId)->lockForUpdate()->first();

            if ($user->owns($item)) {
                throw new RuntimeException('shop.already_owned');
            }

            if ((int) $user->credits < $item->price) {
                throw new RuntimeException('shop.not_enough');
            }

            $user->credits = (int) $user->credits - $item->price;
            if ($equip) {
                $user->{$item->column()} = $item->id;
            }
            $user->save();

            $user->items()->attach($item->id, ['created_at' => now()]);

            CreditTransaction::create([
                'user' => $userId,
                'amount' => -$item->price,
                'reason' => 'purchase',
            ]);
        });
    }

    /**
     * Equips an item the user owns. Items bought in the Discord store are synced first.
     * Free items are added to the user's items when they are equipped.
     *
     * @throws RuntimeException shop.not_owned
     */
    public function equip(string $userId, ShopItem $item): void
    {
        $this->syncPurchases($userId);

        $user = BotUser::forDiscordId($userId);
        if (! $user->owns($item)) {
            throw new RuntimeException('shop.not_owned');
        }

        $user->{$item->column()} = $item->id;
        $user->save();

        if ($item->isFree()) {
            $user->items()->syncWithoutDetaching([$item->id => ['created_at' => now()]]);
        }
    }

    /**
     * Takes off the equipped item of a type, e.g. the background.
     *
     * @param  string  $userId
     * @param  string  $type  A key of ShopItem::COLUMNS.
     */
    public function unequip(string $userId, string $type): void
    {
        $user = BotUser::forDiscordId($userId);
        $user->{ShopItem::COLUMNS[$type]} = null;
        $user->save();
    }

    /**
     * Changes a user's credits as the bot owner and logs it. Taking away never goes below zero.
     * Returns the new balance.
     */
    public function adjustCredits(string $userId, int $amount): int
    {
        return DB::transaction(function () use ($userId, $amount) {
            $user = BotUser::forDiscordId($userId);
            if (! $user->exists) {
                $user->save();
            }
            $user = BotUser::query()->whereKey($userId)->lockForUpdate()->first();
            $balance = (int) $user->credits;
            $change = $amount < 0 ? -min($balance, -$amount) : $amount;

            if ($change !== 0) {
                $user->credits = $balance + $change;
                $user->save();
                CreditTransaction::create(['user' => $userId, 'amount' => $change, 'reason' => 'owner']);
            }

            return $balance + $change;
        });
    }

    /**
     * Gives the user their daily credits if the last claim is at least a day ago.
     * The reward grows with the streak of days in a row, up to ten days. The claim is logged as a credit transaction.
     * If it is too early, wait is the number of seconds until the next claim is possible.
     *
     * @return array{claimed: false, wait: int}|array{claimed: true, amount: int, streak: int}
     */
    public function claimDaily(string $userId): array
    {
        return DB::transaction(function () use ($userId) {
            $user = $this->lockedUser($userId);
            $since = $user->daily_at ? (int) $user->daily_at->diffInSeconds(now(), true) : null;

            if ($since !== null && $since < self::DAY) {
                return ['claimed' => false, 'wait' => self::DAY - $since];
            }

            $streak = $since !== null && $since < 2 * self::DAY ? (int) $user->daily_streak + 1 : 1;
            $amount = (int) config('shiori.daily.reward') + min(max($streak - 1, 0), 10) * (int) config('shiori.daily.streak_bonus');

            $user->daily_at = now();
            $user->daily_streak = $streak;
            $user->credits = (int) $user->credits + $amount;
            $user->save();
            CreditTransaction::create(['user' => $userId, 'amount' => $amount, 'reason' => 'daily']);

            return ['claimed' => true, 'amount' => $amount, 'streak' => $streak];
        });
    }

    /**
     * Collects what the credits page shows: balance, streak, the time of the next daily reward and
     * the latest transactions. The next_daily value is null when the reward can be claimed right now.
     *
     * @param  string  $userId
     * @param  int  $history  How many transactions to load.
     * @return array{credits: int, streak: int, next_daily: Carbon|null, history: Collection<int, CreditTransaction>}
     */
    public function creditsOverview(string $userId, int $history = 15): array
    {
        $user = BotUser::query()->find($userId);
        $since = $user?->daily_at ? (int) $user->daily_at->diffInSeconds(now(), true) : null;

        return [
            'credits' => (int) $user?->credits,
            'streak' => $since !== null && $since < 2 * self::DAY ? (int) $user->daily_streak : 0,
            'next_daily' => $since !== null && $since < self::DAY ? $user->daily_at->copy()->addSeconds(self::DAY) : null,
            'history' => CreditTransaction::query()->where('user', $userId)->orderByDesc('id')->limit($history)->get(),
        ];
    }

    /**
     * Sends credits from one user to another and logs it for both. Returns the sender's new balance.
     * Both users are locked in a fixed order, so two transfers between the same users can't deadlock.
     *
     * @throws RuntimeException credits.amount_invalid, credits.pay_self or shop.not_enough
     */
    public function transferCredits(string $fromId, string $toId, int $amount): int
    {
        if ($amount < 1) {
            throw new RuntimeException('credits.amount_invalid');
        }
        if ($fromId === $toId) {
            throw new RuntimeException('credits.pay_self');
        }

        return DB::transaction(function () use ($fromId, $toId, $amount) {
            $locked = collect([$fromId, $toId])->sort(SORT_STRING)->mapWithKeys(fn ($id) => [$id => $this->lockedUser($id)]);
            $sender = $locked[$fromId];
            $receiver = $locked[$toId];
            if ((int) $sender->credits < $amount) {
                throw new RuntimeException('shop.not_enough');
            }

            $sender->credits = (int) $sender->credits - $amount;
            $sender->save();
            $receiver->credits = (int) $receiver->credits + $amount;
            $receiver->save();
            CreditTransaction::create(['user' => $fromId, 'amount' => -$amount, 'reason' => 'transfer_out', 'reference' => null]);
            CreditTransaction::create(['user' => $toId, 'amount' => $amount, 'reason' => 'transfer_in', 'reference' => null]);

            return (int) $sender->credits;
        });
    }

    /**
     * Loads the user and locks the row until the transaction ends. Creates the user if needed.
     */
    private function lockedUser(string $userId): BotUser
    {
        $user = BotUser::forDiscordId($userId);
        if (! $user->exists) {
            $user->save();
        }

        return BotUser::query()->whereKey($userId)->lockForUpdate()->first();
    }

    /**
     * Gives a user an item for free. Returns false if they already have it.
     */
    public function giveItem(string $userId, ShopItem $item): bool
    {
        $user = BotUser::forDiscordId($userId);
        if (! $user->exists) {
            $user->save();
        }
        if ($user->items()->whereKey($item->id)->exists()) {
            return false;
        }
        $user->items()->attach($item->id, ['created_at' => now()]);

        return true;
    }

    /**
     * Takes an item away and unequips it if it was equipped. Returns false if the user didn't have it.
     */
    public function takeItem(string $userId, ShopItem $item): bool
    {
        $user = BotUser::query()->find($userId);
        if (! $user) {
            return false;
        }
        $removed = $user->items()->detach($item->id) > 0;
        if ($user->{$item->column()} === $item->id) {
            $user->{$item->column()} = null;
            $user->save();
        }

        return $removed;
    }

    /**
     * Adds the items the user bought in the Discord store and still has access to.
     */
    public function syncPurchases(string $userId): void
    {
        $skus = Entitlement::query()->active()->where('user_id', $userId)->pluck('sku_id')->map(fn ($sku) => (string) $sku)->all();
        if ($skus === []) {
            return;
        }

        $items = ShopItem::query()->whereIn('sku_id', $skus)->pluck('id');
        if ($items->isEmpty()) {
            return;
        }

        $user = BotUser::forDiscordId($userId);
        if (! $user->exists) {
            $user->save();
        }
        $user->items()->syncWithoutDetaching($items->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());
    }

    /**
     * Returns how many tags the user may own: the free limit plus the bought slots, capped at the maximum.
     */
    public function tagLimit(string $userId): int
    {
        $user = BotUser::query()->find($userId);

        return min(
            (int) config('shiori.tags.max_limit'),
            (int) config('shiori.tags.free_limit') + (int) $user?->tag_slots * (int) config('shiori.tags.slot_size'),
        );
    }

    /**
     * Buys one more batch of tag slots with credits.
     *
     * @throws RuntimeException tags.slots_max or shop.not_enough
     */
    public function buyTagSlots(string $userId): void
    {
        $price = (int) config('shiori.tags.slot_price');

        DB::transaction(function () use ($userId, $price) {
            $user = BotUser::forDiscordId($userId);
            if (! $user->exists) {
                $user->save();
            }
            $user = BotUser::query()->whereKey($userId)->lockForUpdate()->first();

            if ($this->tagLimit($userId) >= (int) config('shiori.tags.max_limit')) {
                throw new RuntimeException('tags.slots_max');
            }

            if ((int) $user->credits < $price) {
                throw new RuntimeException('shop.not_enough');
            }

            $user->credits = (int) $user->credits - $price;
            $user->tag_slots = (int) $user->tag_slots + 1;
            $user->save();

            CreditTransaction::create([
                'user' => $userId,
                'amount' => -$price,
                'reason' => 'tag_slots',
            ]);
        });
    }
}
