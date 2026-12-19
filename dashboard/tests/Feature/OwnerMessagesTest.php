<?php

namespace Tests\Feature;

use App\Livewire\OwnerMessages;
use App\Models\BotUser;
use App\Models\DashboardUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = '402483602094555138';

    private const USER = '123456789012345678';

    private const CLOSED = '123456789012345679';

    protected function setUp(): void
    {
        parent::setUp();
        config(['shiori.owner_id' => self::OWNER, 'services.discord.bot_token' => 'test', 'shiori.support_invite' => 'https://discord.gg/test']);
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/users/@me/channels')) {
                return $request['recipient_id'] === self::CLOSED
                    ? Http::response(['message' => 'Cannot send messages to this user'], 403)
                    : Http::response(['id' => '42']);
            }
            if (str_contains($request->url(), '/messages')) {
                return Http::response(['id' => '1']);
            }
            if (str_contains($request->url(), '/users/'.self::CLOSED)) {
                return Http::response(['id' => self::CLOSED, 'username' => 'closed', 'global_name' => 'Closed']);
            }

            return Http::response(['message' => 'Unknown User'], 404);
        });
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        DashboardUser::create(['id' => (int) self::USER, 'username' => 'someone', 'global_name' => 'Someone']);
    }

    /** @return list<array<string, mixed>> */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/messages'))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values()
            ->all();
    }

    public function test_only_the_owner_can_open_it(): void
    {
        $this->get(route('owner.messages'))->assertOk()->assertSee(__('owner.messages_title'));
        $this->get(route('owner.user', self::USER))->assertSee(route('owner.messages', ['to' => self::USER]), false);

        $this->actingAs(DashboardUser::query()->find(self::USER));
        $this->get(route('owner.messages'))->assertForbidden();
    }

    public function test_users_are_found_by_name_and_by_id(): void
    {
        Livewire::test(OwnerMessages::class, ['to' => null])
            ->set('search', 'some')
            ->assertSee('Someone')
            ->call('addRecipient', self::USER)
            ->assertSet('search', '')
            ->set('search', 'some')
            ->assertDontSee('@someone')
            ->set('search', self::CLOSED)
            ->assertSee('Closed')
            ->set('search', '999999999999999999')
            ->assertSee(__('owner.messages_no_match'))
            ->call('addRecipient', '999999999999999999')
            ->assertHasErrors('search');
    }

    public function test_the_message_arrives_in_the_recipients_language(): void
    {
        BotUser::forDiscordId(self::USER)->forceFill(['language' => 'de_de'])->save();

        Livewire::test(OwnerMessages::class, ['to' => self::USER])
            ->assertSee('Someone')
            ->set('text', 'Hallo **du**')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee(__('owner.messages_sent', ['sent' => 1, 'total' => 1]))
            ->assertSet('recipients', [])
            ->assertSet('text', '');

        $message = $this->sentMessages()[0];
        $this->assertSame('Hallo **du**', $message['embeds'][0]['description']);
        $this->assertSame(__('owner.message_dm_title', [], 'de'), $message['embeds'][0]['title']);
        $this->assertSame('https://discord.gg/test', $message['components'][0]['components'][0]['url']);
        $this->assertSame([], $message['allowed_mentions']['parse']);
    }

    public function test_unreachable_users_are_reported_and_kept(): void
    {
        Livewire::test(OwnerMessages::class, ['to' => self::USER])
            ->call('addRecipient', self::CLOSED)
            ->set('text', 'Hi')
            ->call('send')
            ->assertSee(__('owner.messages_sent', ['sent' => 1, 'total' => 2]))
            ->assertSee(__('owner.messages_failed', ['names' => 'Closed']))
            ->assertSet('recipients', fn (array $recipients) => array_map('strval', array_keys($recipients)) === [self::CLOSED])
            ->assertSet('text', 'Hi');

        $this->assertSame(__('owner.message_dm_title', [], 'en'), $this->sentMessages()[0]['embeds'][0]['title']);
    }

    public function test_recipients_and_text_are_required(): void
    {
        Livewire::test(OwnerMessages::class, ['to' => null])
            ->set('text', 'Hi')
            ->call('send')
            ->assertHasErrors('recipients')
            ->call('addRecipient', self::USER)
            ->set('text', str_repeat('a', 4001))
            ->call('send')
            ->assertHasErrors('text');

        $this->assertSame([], $this->sentMessages());
    }
}
