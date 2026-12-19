<?php

namespace Tests\Feature;

use App\Livewire\OwnerConversation;
use App\Livewire\OwnerMessages;
use App\Models\BlacklistEntry;
use App\Models\BotUser;
use App\Models\DashboardUser;
use App\Models\OwnerMessage;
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
        config([
            'shiori.owner_id' => self::OWNER,
            'services.discord.bot_token' => 'bot-token',
            'shiori.support_invite' => 'https://discord.gg/test',
            'shiori.deepl_key' => 'key:fx',
        ]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'deepl.com')) {
                // Texts starting with Hi count as English, everything else as German.
                $text = $request['text'][0];
                $source = str_starts_with($text, 'Hi') ? 'EN' : 'DE';
                $same = $source === strtok($request['target_lang'], '-');

                return Http::response(['translations' => [['detected_source_language' => $source, 'text' => $same ? $text : '['.$request['target_lang'].'] '.$text]]]);
            }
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
        BotUser::forDiscordId(self::OWNER)->forceFill(['language' => 'de_de'])->save();
        $this->actingAs(DashboardUser::create(['id' => (int) self::OWNER, 'username' => 'newtox']));
        DashboardUser::create(['id' => (int) self::USER, 'username' => 'someone', 'global_name' => 'Someone']);
    }

    /** @return list<array<string, mixed>> */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), 'discord.com') && str_contains($request->url(), '/messages'))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values()
            ->all();
    }

    private function fromBot(array $payload, ?string $secret = 'bot-token')
    {
        $body = json_encode(['time' => time(), ...$payload]);
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
        if ($secret !== null) {
            $headers['X-Shiori-Signature'] = hash_hmac('sha256', $body, $secret);
        }

        // Like in the stack: the bot reaches the dashboard by its internal address.
        return $this->call('POST', 'http://shiori-dashboard:8080/internal/messages', [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    public function test_only_the_owner_can_open_it(): void
    {
        $this->get(route('owner.messages'))->assertOk()->assertSee(__('owner.messages_title'));
        $this->get(route('owner.messages.show', self::USER))->assertOk()->assertSee('Someone');
        $this->get(route('owner.user', self::USER))->assertSee(route('owner.messages', ['to' => self::USER]), false);

        $this->actingAs(DashboardUser::query()->find(self::USER));
        $this->get(route('owner.messages'))->assertForbidden();
        $this->get(route('owner.messages.show', self::USER))->assertForbidden();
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

    public function test_the_translation_comes_first_and_the_original_below_it(): void
    {
        BotUser::forDiscordId(self::USER)->forceFill(['language' => 'ja_jp', 'color' => '#ff0080'])->save();

        Livewire::test(OwnerMessages::class, ['to' => self::USER])
            ->set('text', 'Hallo **du**')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee(__('owner.messages_sent', ['sent' => 1, 'total' => 1]))
            ->assertSet('recipients', [])
            ->assertSet('text', '');

        $embed = $this->sentMessages()[0]['embeds'][0];
        $this->assertSame('[JA] Hallo **du**', $embed['description']);
        $this->assertSame(0xFF0080, $embed['color']);
        $this->assertSame(__('owner.message_dm_title', [], 'ja'), $embed['title']);
        $this->assertSame([['name' => __('owner.message_dm_original', [], 'ja'), 'value' => 'Hallo **du**']], $embed['fields']);
        $this->assertSame(__('owner.message_dm_translated', [], 'ja'), $embed['footer']['text']);

        $buttons = $this->sentMessages()[0]['components'][0]['components'];
        $this->assertSame(['owner_reply', __('owner.message_dm_reply', [], 'ja')], [$buttons[0]['custom_id'], $buttons[0]['label']]);
        $this->assertSame('https://discord.gg/test', $buttons[1]['url']);

        $saved = OwnerMessage::query()->sole();
        $this->assertSame([self::USER, true, 'Hallo **du**', '[JA] Hallo **du**', 'ja', true], [$saved->user_id, $saved->from_owner, $saved->content, $saved->translation, $saved->translation_locale, $saved->delivered]);
    }

    public function test_the_same_language_gets_only_the_original(): void
    {
        BotUser::forDiscordId(self::USER)->forceFill(['language' => 'de_de'])->save();

        Livewire::test(OwnerMessages::class, ['to' => self::USER])->set('text', 'Hallo')->call('send');

        $embed = $this->sentMessages()[0]['embeds'][0];
        $this->assertSame('Hallo', $embed['description']);
        $this->assertArrayNotHasKey('fields', $embed);
        $this->assertNull(OwnerMessage::query()->sole()->translation);
    }

    public function test_without_a_deepl_key_nothing_is_translated(): void
    {
        config(['shiori.deepl_key' => null]);

        Livewire::test(OwnerMessages::class, ['to' => self::USER])
            ->assertSee(__('owner.messages_translation_off'))
            ->set('text', 'Hallo')
            ->call('send');

        $this->assertSame('Hallo', $this->sentMessages()[0]['embeds'][0]['description']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'deepl.com'));
    }

    public function test_long_originals_are_split_into_several_fields(): void
    {
        $text = str_repeat('Wort ', 400);

        Livewire::test(OwnerMessages::class, ['to' => self::USER])->set('text', $text)->call('send');

        $fields = $this->sentMessages()[0]['embeds'][0]['fields'];
        $this->assertCount(2, $fields);
        $this->assertSame(trim($text), $fields[0]['value'].' '.$fields[1]['value']);
        $this->assertLessThanOrEqual(1024, mb_strlen($fields[0]['value']));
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

        $this->assertFalse(OwnerMessage::query()->where('user_id', self::CLOSED)->sole()->delivered);
    }

    public function test_recipients_and_text_are_required(): void
    {
        Livewire::test(OwnerMessages::class, ['to' => null])
            ->set('text', 'Hi')
            ->call('send')
            ->assertHasErrors('recipients')
            ->call('addRecipient', self::USER)
            ->set('text', str_repeat('a', 2001))
            ->call('send')
            ->assertHasErrors('text');

        $this->assertSame([], $this->sentMessages());
    }

    public function test_the_bot_sends_owner_messages_through_the_dashboard(): void
    {
        $this->fromBot(['direction' => 'to_user', 'user' => self::USER, 'text' => 'Hallo'])
            ->assertOk()->assertExactJson(['delivered' => true]);
        $this->fromBot(['direction' => 'to_user', 'user' => self::CLOSED, 'text' => 'Hallo'])
            ->assertOk()->assertExactJson(['delivered' => false]);
        $this->fromBot(['direction' => 'to_user', 'user' => self::USER, 'text' => 'Hallo'], 'wrong')
            ->assertUnauthorized();

        $this->assertSame(2, OwnerMessage::query()->where('from_owner', true)->count());
    }

    public function test_replies_reach_the_owner_translated_with_an_answer_button(): void
    {
        $this->fromBot(['direction' => 'to_owner', 'user' => self::USER, 'user_name' => 'Someone', 'text' => 'Hi'])
            ->assertForbidden();

        OwnerMessage::create(['user_id' => self::USER, 'from_owner' => true, 'content' => 'Hallo']);

        $this->fromBot(['direction' => 'to_owner', 'user' => self::USER, 'user_name' => 'Someone', 'text' => 'Hi back'])
            ->assertOk()->assertExactJson(['delivered' => true]);

        $reply = OwnerMessage::query()->where('from_owner', false)->sole();
        $this->assertSame(['Hi back', '[DE] Hi back', 'de'], [$reply->content, $reply->translation, $reply->translation_locale]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/users/@me/channels') && $request['recipient_id'] === self::OWNER);
        $message = $this->sentMessages()[0];
        $this->assertSame(__('owner.message_reply_title', ['name' => 'Someone'], 'de'), $message['embeds'][0]['title']);
        $this->assertSame(0x7289DA, $message['embeds'][0]['color']);
        $this->assertSame('[DE] Hi back', $message['embeds'][0]['description']);
        $this->assertSame('owner_answer:'.self::USER, $message['components'][0]['components'][0]['custom_id']);
        $this->assertSame(config('app.url').'/owner/messages/'.self::USER, $message['components'][0]['components'][1]['url']);
    }

    public function test_replies_are_limited_and_blocked_users_cannot_reply(): void
    {
        OwnerMessage::create(['user_id' => self::USER, 'from_owner' => true, 'content' => 'Hallo']);

        foreach (range(1, 5) as $i) {
            $this->fromBot(['direction' => 'to_owner', 'user' => self::USER, 'user_name' => 'Someone', 'text' => "Hi $i"])->assertOk();
        }
        $this->fromBot(['direction' => 'to_owner', 'user' => self::USER, 'user_name' => 'Someone', 'text' => 'Hi 6'])->assertStatus(429);

        OwnerMessage::create(['user_id' => self::CLOSED, 'from_owner' => true, 'content' => 'Hallo']);
        BlacklistEntry::create(['user' => self::CLOSED, 'created_at' => now()]);
        $this->fromBot(['direction' => 'to_owner', 'user' => self::CLOSED, 'user_name' => 'Closed', 'text' => 'Hi'])->assertForbidden();
    }

    public function test_conversations_show_unread_replies_until_opened(): void
    {
        OwnerMessage::create(['user_id' => self::USER, 'from_owner' => true, 'content' => 'Hallo', 'translation' => 'Hello', 'translation_locale' => 'en']);
        OwnerMessage::create(['user_id' => self::USER, 'from_owner' => false, 'content' => 'Thanks a lot', 'translation' => 'Vielen Dank', 'translation_locale' => 'de']);

        Livewire::test(OwnerMessages::class, ['to' => null])
            ->assertSee('Someone')
            ->assertSee('Vielen Dank')
            ->assertSee(__('owner.messages_unread', ['count' => 1]));
        $this->get(route('owner'))->assertSee(__('owner.messages_unread', ['count' => 1]));

        Livewire::test(OwnerConversation::class, ['userId' => self::USER])
            ->assertSeeInOrder(['Hallo', 'Hello', 'Vielen Dank', 'Thanks a lot'])
            ->assertSee(__('owner.messages_show_translation', ['language' => 'English']));

        $this->assertSame(0, OwnerMessage::query()->unread()->count());
        Livewire::test(OwnerMessages::class, ['to' => null])->assertDontSee(__('owner.messages_unread', ['count' => 1]));
    }

    public function test_the_owner_can_answer_in_the_conversation(): void
    {
        Livewire::test(OwnerConversation::class, ['userId' => self::USER])
            ->set('text', 'Noch eine Frage')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('text', '')
            ->assertSee('Noch eine Frage');

        Livewire::test(OwnerConversation::class, ['userId' => self::CLOSED])
            ->set('text', 'Hallo')
            ->call('reply')
            ->assertSee(__('owner.messages_reply_failed'))
            ->assertSee(__('owner.messages_not_delivered'))
            ->assertSet('text', 'Hallo');
    }

    public function test_users_who_never_used_the_bot_get_shioris_green(): void
    {
        Livewire::test(OwnerMessages::class, ['to' => self::USER])->set('text', 'Hallo')->call('send');

        $this->assertSame(0x6DBE33, $this->sentMessages()[0]['embeds'][0]['color']);
    }
}
