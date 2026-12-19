<?php

namespace Tests\Feature;

use App\Livewire\OwnerBackgrounds;
use App\Livewire\OwnerReports;
use App\Models\BlacklistEntry;
use App\Models\BotUser;
use App\Models\DashboardUser;
use App\Models\ShopItem;
use App\Models\Tag;
use App\Models\TagReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = '402483602094555138';

    protected function setUp(): void
    {
        parent::setUp();
        config(['shiori.owner_id' => self::OWNER]);
    }

    public function test_only_the_owner_sees_the_owner_page(): void
    {
        $this->actingAs(DashboardUser::create(['id' => 1234567890123456, 'username' => 'someone']));
        $this->get('/owner')->assertForbidden();
        $this->get('/profile')->assertDontSee(route('owner'));

        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        $this->get('/owner')->assertOk();
        $this->get('/profile')->assertSee(route('owner'));
    }

    public function test_delete_reported_tag_and_blacklist_owner(): void
    {
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        $tag = Tag::create(['name' => 'spam', 'owner' => '77', 'content' => 'buy stuff']);
        $report = TagReport::create(['tag_id' => $tag->id, 'reporter' => '88', 'reason' => 'spam']);

        Livewire::test(OwnerReports::class)->assertSee('buy stuff')->call('deleteTag', $report->id, true);

        $this->assertNull($tag->fresh());
        $this->assertNull($report->fresh());
        $this->assertTrue(BlacklistEntry::where('user', '77')->exists());
    }

    public function test_upload_and_delete_background(): void
    {
        Storage::fake('local');
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));

        Livewire::test(OwnerBackgrounds::class)
            ->set('upload', UploadedFile::fake()->image('bg.png', 1000, 600))
            ->set('newName', 'Mine')
            ->set('newPrice', 42)
            ->call('add')
            ->assertHasNoErrors();

        $bg = ShopItem::where('name', 'Mine')->first();
        $this->assertSame(42, $bg->price);
        $this->assertFalse($bg->isSeasonal());

        Livewire::test(OwnerBackgrounds::class)
            ->set('upload', UploadedFile::fake()->image('snow.png', 1000, 600))
            ->set('newName', 'Snow')
            ->set('newSeasonFrom', '2026-12-01')
            ->call('add')
            ->assertHasErrors(['newSeasonTo'])
            ->set('newSeasonTo', '2027-01-06')
            ->call('add')
            ->assertHasNoErrors();
        $this->assertSame(['season_from' => '12-01', 'season_to' => '01-06'], ShopItem::where('name', 'Snow')->first()->only('season_from', 'season_to'));
        Storage::disk('local')->assertExists('backgrounds/'.$bg->file);

        $user = BotUser::forDiscordId('5');
        $user->background_id = $bg->id;
        $user->save();

        Livewire::test(OwnerBackgrounds::class)->call('delete', $bg->id);
        $this->assertNull($bg->fresh());
        $this->assertNull(BotUser::find('5')->background_id);
        Storage::disk('local')->assertMissing('backgrounds/'.$bg->file);
    }

    public function test_item_changes_are_saved_right_away(): void
    {
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        $item = ShopItem::create(['name' => 'Ocean', 'file' => 'ocean.jpg', 'price' => 500]);
        ShopItem::create(['name' => 'Forest', 'file' => 'forest.jpg', 'price' => 500]);

        $component = Livewire::test(OwnerBackgrounds::class)
            ->set("rows.{$item->id}.price", '750')
            ->set("rows.{$item->id}.sku_id", '1300000000000000001')
            ->set("rows.{$item->id}.active", false)
            ->set("rows.{$item->id}.name", 'Deep Ocean')
            ->assertHasNoErrors()
            ->assertDispatched('saved');

        $item->refresh();
        $this->assertSame('Deep Ocean', $item->name);
        $this->assertSame(750, $item->price);
        $this->assertSame('1300000000000000001', $item->sku_id);
        $this->assertTrue($item->forMoney());
        $this->assertFalse($item->active);

        $component->set("rows.{$item->id}.season_from", '2026-12-01')->assertHasNoErrors();
        $this->assertNull($item->fresh()->season_from);
        $component->set("rows.{$item->id}.season_to", '2027-01-06')->assertHasNoErrors();
        $this->assertSame(['12-01', '01-06'], [$item->fresh()->season_from, $item->fresh()->season_to]);
        $component->set("rows.{$item->id}.season_from", '')->set("rows.{$item->id}.season_to", '');
        $this->assertNull($item->fresh()->season_to);

        $component->set("rows.{$item->id}.name", 'Forest')->assertHasErrors("rows.{$item->id}.name");
        $component->set("rows.{$item->id}.name", 'Deep Ocean')->set("rows.{$item->id}.sku_id", 'abc')->assertHasErrors("rows.{$item->id}.sku_id");
        $this->assertSame('Deep Ocean', $item->fresh()->name);
    }

    public function test_upload_an_animated_frame(): void
    {
        if (! class_exists(\Imagick::class)) {
            $this->markTestSkipped('Imagick is not installed.');
        }
        Storage::fake('local');
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));

        $gif = UploadedFile::fake()->createWithContent('ring.gif', file_get_contents(resource_path('shop/frame-rainbow.gif')));

        Livewire::test(OwnerBackgrounds::class)
            ->set('newType', ShopItem::FRAME)
            ->set('upload', $gif)
            ->set('newName', 'Spin')
            ->set('newPrice', 100)
            ->call('add')
            ->assertHasNoErrors()
            ->set('newType', ShopItem::FRAME)
            ->set('upload', UploadedFile::fake()->image('again.png', 392, 392))
            ->set('newName', 'Spin')
            ->call('add')
            ->assertHasErrors('newName');

        $frame = ShopItem::where('name', 'Spin')->sole();
        $this->assertSame(ShopItem::FRAME, $frame->type);
        $this->assertTrue($frame->animated);

        $user = BotUser::forDiscordId('5');
        $user->frame_id = $frame->id;
        $user->save();

        Livewire::test(OwnerBackgrounds::class)->call('delete', $frame->id);
        $this->assertNull(BotUser::find('5')->frame_id);
    }

    public function test_non_owner_cannot_use_owner_components(): void
    {
        $this->actingAs(DashboardUser::create(['id' => 1234567890123456, 'username' => 'someone']));
        Livewire::test(OwnerReports::class)->assertForbidden();
    }

    public function test_overview_shows_the_numbers_and_links_every_section(): void
    {
        config(['services.discord.bot_token' => 'test']);
        Http::fake(['*/users/@me/guilds*' => Http::response([['id' => '1'], ['id' => '2']])]);
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        $tag = Tag::create(['name' => 'spam', 'owner' => '77', 'content' => 'x']);
        TagReport::create(['tag_id' => $tag->id, 'reporter' => '88', 'reason' => 'spam']);
        BotUser::forDiscordId('77')->forceFill(['commands_used' => 1500])->save();

        $response = $this->get('/owner')->assertOk()
            ->assertSee(__('owner.overview_open', ['count' => 1]))
            ->assertSee("1\u{00A0}500", false);
        foreach (['owner.reports', 'owner.users', 'owner.backgrounds', 'owner.blacklist', 'owner.premium'] as $route) {
            $response->assertSee(route($route));
        }

        $this->get('/owner/reports')->assertOk()->assertSee('spam');
    }
}
