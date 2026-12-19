<?php

namespace Tests\Feature;

use App\Livewire\Shop;
use App\Models\BotUser;
use App\Models\DashboardUser;
use App\Models\Entitlement;
use App\Models\ShopItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    private const USER = '123456789012345678';

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            ['Network', 0, false], ['Ocean', 500, false], ['Forest', 500, false],
            ['Synthwave', 1500, false], ['Galaxy', 0, true],
        ] as $i => [$name, $price, $exclusive]) {
            ShopItem::create(['name' => $name, 'file' => strtolower($name).'.jpg', 'price' => $price, 'sku_id' => $exclusive ? '900' : null, 'sort' => $i]);
        }

        $this->actingAs(DashboardUser::create(['id' => (int) self::USER, 'username' => 'newtox']));
    }

    private function credits(int $amount): void
    {
        $user = BotUser::forDiscordId(self::USER);
        $user->credits = $amount;
        $user->save();
    }

    public function test_shop_page_lists_the_backgrounds(): void
    {
        $this->get('/shop')->assertOk()->assertSee('Ocean')->assertSee('Synthwave');
    }

    public function test_buying_can_skip_equipping(): void
    {
        $this->credits(800);
        $ocean = ShopItem::where('name', 'Ocean')->first();

        Livewire::test(Shop::class)
            ->call('startBuy', $ocean->id)
            ->assertSet('buyingId', $ocean->id)
            ->assertSee(__('shop.buy_and_use'))
            ->assertSee(__('shop.buy_only'))
            ->call('buy', $ocean->id, false)
            ->assertSet('success', true)
            ->assertSet('buyingId', null)
            ->assertSee(__('shop.bought_only'));

        $user = BotUser::find(self::USER);
        $this->assertSame(300, $user->credits);
        $this->assertNull($user->background_id);
        $this->assertTrue($user->items()->whereKey($ocean->id)->exists());
    }

    public function test_buying_takes_credits_and_equips(): void
    {
        $this->credits(800);
        $ocean = ShopItem::where('name', 'Ocean')->first();

        Livewire::test(Shop::class)->call('buy', $ocean->id)->assertSet('success', true);

        $user = BotUser::find(self::USER);
        $this->assertSame(300, $user->credits);
        $this->assertSame($ocean->id, $user->background_id);
        $this->assertTrue($user->items()->whereKey($ocean->id)->exists());
        $this->assertDatabaseHas('credit_transactions', ['user' => self::USER, 'amount' => -500, 'reason' => 'purchase']);
    }

    public function test_cannot_buy_without_enough_credits_or_twice(): void
    {
        $this->credits(100);
        $synth = ShopItem::where('name', 'Synthwave')->first();

        Livewire::test(Shop::class)->call('buy', $synth->id)->assertSet('success', false);
        $this->assertSame(100, BotUser::find(self::USER)->credits);

        $this->credits(5000);
        Livewire::test(Shop::class)->call('buy', $synth->id)->assertSet('success', true);
        Livewire::test(Shop::class)->call('buy', $synth->id)->assertSet('success', false);
        $this->assertSame(3500, BotUser::find(self::USER)->credits);
    }

    public function test_exclusive_items_are_bought_in_discord(): void
    {
        config(['services.discord.client_id' => '561253410591211520']);
        $this->credits(10000);
        $galaxy = ShopItem::where('name', 'Galaxy')->first();

        $this->get('/shop')->assertOk()->assertSee(__('shop.exclusive'))
            ->assertSee('https://discord.com/application-directory/561253410591211520/store/900', false);
        Livewire::test(Shop::class)->call('buy', $galaxy->id)->assertSet('success', false);
        Livewire::test(Shop::class)->call('equip', $galaxy->id)->assertSet('success', false);
        $this->assertSame(10000, BotUser::find(self::USER)->credits);

        Entitlement::create(['id' => '1', 'sku_id' => '900', 'user_id' => self::USER, 'type' => 2, 'deleted' => false, 'consumed' => false]);

        Livewire::test(Shop::class)->call('equip', $galaxy->id)->assertSet('success', true);
        $user = BotUser::find(self::USER);
        $this->assertSame($galaxy->id, $user->background_id);
        $this->assertTrue($user->items()->whereKey($galaxy->id)->exists());
    }

    public function test_free_background_can_be_equipped_without_buying(): void
    {
        $this->credits(800);
        $ocean = ShopItem::where('name', 'Ocean')->first();
        Livewire::test(Shop::class)->call('buy', $ocean->id);

        $network = ShopItem::where('name', 'Network')->first();
        Livewire::test(Shop::class)->call('equip', $network->id)->assertSet('success', true);
        $this->assertSame($network->id, BotUser::find(self::USER)->background_id);

        $forest = ShopItem::where('name', 'Forest')->first();
        Livewire::test(Shop::class)->call('equip', $forest->id)->assertSet('success', false);
    }

    public function test_can_go_back_to_the_default_background(): void
    {
        $this->credits(800);
        $ocean = ShopItem::where('name', 'Ocean')->first();
        Livewire::test(Shop::class)->call('buy', $ocean->id);

        Livewire::test(Shop::class)->call('useDefault')->assertSet('success', true);
        $this->assertNull(BotUser::find(self::USER)->background_id);
    }

    public function test_shop_without_backgrounds_shows_a_hint(): void
    {
        ShopItem::query()->delete();
        $this->get('/shop')->assertOk()->assertSee(__('shop.empty'));
    }

    public function test_frames_and_bars_are_bought_and_equipped_separately(): void
    {
        $this->credits(3000);
        $ocean = ShopItem::where('name', 'Ocean')->first();
        $frame = ShopItem::create(['name' => 'Gold Ring', 'type' => ShopItem::FRAME, 'file' => 'gold.png', 'price' => 1000]);
        $bar = ShopItem::create(['name' => 'Candy Bar', 'type' => ShopItem::BAR, 'file' => 'candy.png', 'price' => 400]);

        Livewire::test(Shop::class)
            ->call('buy', $ocean->id)
            ->call('buy', $frame->id)
            ->call('buy', $bar->id)
            ->assertSet('success', true);

        $user = BotUser::find(self::USER);
        $this->assertSame([$ocean->id, $frame->id, $bar->id], [$user->background_id, $user->frame_id, $user->bar_id]);
        $this->assertSame(1100, $user->credits);

        Livewire::test(Shop::class)->set('tab', ShopItem::FRAME)->call('useDefault')->assertSet('success', true);
        $user->refresh();
        $this->assertNull($user->frame_id);
        $this->assertSame($ocean->id, $user->background_id);
        $this->assertSame($bar->id, $user->bar_id);
    }

    public function test_tabs_list_only_items_of_their_kind(): void
    {
        ShopItem::create(['name' => 'Gold Ring', 'type' => ShopItem::FRAME, 'file' => 'gold.png', 'price' => 1000, 'animated' => true]);

        Livewire::test(Shop::class)
            ->assertSee('Ocean')->assertDontSee('Gold Ring')
            ->call('selectTab', ShopItem::FRAME)
            ->assertSee('Gold Ring')->assertDontSee('Ocean')->assertSee(__('shop.animated'))
            ->call('selectTab', 'nonsense')
            ->assertSet('tab', ShopItem::BACKGROUND);
    }

    public function test_preview_url_carries_each_kind(): void
    {
        $frame = ShopItem::create(['name' => 'Gold Ring', 'type' => ShopItem::FRAME, 'file' => 'gold.png', 'price' => 1000]);
        $ocean = ShopItem::where('name', 'Ocean')->first();

        Livewire::test(Shop::class)
            ->call('preview', $ocean->id)
            ->call('preview', $frame->id)
            ->assertSet('previews', [ShopItem::BACKGROUND => $ocean->id, ShopItem::FRAME => $frame->id])
            ->assertSee('bg='.$ocean->id.'&amp;frame='.$frame->id, false);
    }

    public function test_retired_items_stay_with_their_owners(): void
    {
        $this->credits(800);
        $ocean = ShopItem::where('name', 'Ocean')->first();
        Livewire::test(Shop::class)->call('buy', $ocean->id);
        $network = ShopItem::where('name', 'Network')->first();
        Livewire::test(Shop::class)->call('equip', $network->id);
        $forest = ShopItem::where('name', 'Forest')->first();

        $ocean->update(['active' => false]);
        $network->update(['active' => false]);
        $forest->update(['active' => false]);

        Livewire::test(Shop::class)
            ->assertSee('Ocean')->assertSee('Network')->assertDontSee('Forest')
            ->assertSee(__('shop.retired'))
            ->call('equip', $ocean->id)->assertSet('success', true)
            ->call('equip', $network->id)->assertSet('success', true)
            ->call('buy', $forest->id)->assertSet('success', false);

        $this->assertSame($network->id, BotUser::find(self::USER)->background_id);

        $this->actingAs(DashboardUser::create(['id' => 223456789012345678, 'username' => 'other']));
        Livewire::test(Shop::class)
            ->assertDontSee('Ocean')->assertDontSee('Network')
            ->call('equip', $network->id)->assertSet('success', false)
            ->call('preview', $ocean->id)->assertSet('previews', []);
    }

    public function test_seasons_repeat_every_year_and_may_wrap_around_new_year(): void
    {
        $this->assertTrue(ShopItem::seasonContains('12-01', '01-06', '12-24'));
        $this->assertTrue(ShopItem::seasonContains('12-01', '01-06', '01-06'));
        $this->assertFalse(ShopItem::seasonContains('12-01', '01-06', '01-07'));
        $this->assertFalse(ShopItem::seasonContains('12-01', '01-06', '11-30'));
        $this->assertTrue(ShopItem::seasonContains('06-01', '08-31', '07-15'));
        $this->assertFalse(ShopItem::seasonContains('06-01', '08-31', '09-01'));
    }

    public function test_seasonal_items_are_only_sold_in_their_season(): void
    {
        $this->credits(5000);
        $snow = ShopItem::create(['name' => 'Snowy Night', 'file' => 'snow.jpg', 'price' => 1000, 'season_from' => '12-01', 'season_to' => '01-06']);
        $beach = ShopItem::create(['name' => 'Beach Day', 'file' => 'beach.jpg', 'price' => 1000, 'season_from' => '06-01', 'season_to' => '08-31']);

        Carbon::setTestNow('2026-12-24 12:00:00');
        $this->assertSame(['Snowy Night'], ShopItem::query()->available()->whereIn('id', [$snow->id, $beach->id])->pluck('name')->all());

        Livewire::test(Shop::class)
            ->assertSee('Snowy Night')
            ->assertSee(__('shop.seasonal_until', ['date' => ShopItem::formatSeasonDay('01-06')]))
            ->assertDontSee('Beach Day')
            ->call('buy', $beach->id)->assertSet('success', false)->assertSee(__('shop.out_of_season'))
            ->call('preview', $beach->id)->assertSet('previews', [])
            ->call('buy', $snow->id)->assertSet('success', true);

        Carbon::setTestNow('2027-02-01 12:00:00');
        $this->assertFalse($snow->fresh()->isAvailable());

        Livewire::test(Shop::class)
            ->assertSee('Snowy Night')
            ->assertSee(__('shop.seasonal'))
            ->call('equip', $snow->id)->assertSet('success', true);
        $this->assertSame($snow->id, BotUser::find(self::USER)->background_id);

        $this->actingAs(DashboardUser::create(['id' => 223456789012345678, 'username' => 'other']));
        Livewire::test(Shop::class)->assertDontSee('Snowy Night');

        Carbon::setTestNow();
    }

    public function test_free_seasonal_items_count_as_owned_only_in_season(): void
    {
        $gift = ShopItem::create(['name' => 'Gift', 'file' => 'gift.jpg', 'price' => 0, 'season_from' => '12-01', 'season_to' => '01-06'])->fresh();

        Carbon::setTestNow('2026-12-24 12:00:00');
        $this->assertTrue(BotUser::forDiscordId(self::USER)->owns($gift));

        Carbon::setTestNow('2027-03-01 12:00:00');
        $this->assertFalse(BotUser::forDiscordId(self::USER)->owns($gift));

        Carbon::setTestNow();
    }
}
