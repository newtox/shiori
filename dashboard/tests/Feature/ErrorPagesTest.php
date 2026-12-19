<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_errors_use_the_shiori_pages(): void
    {
        $this->get('/does-not-exist')->assertNotFound()
            ->assertSee(__('errors.404_title'))
            ->assertSee(__('errors.home'))
            ->assertSee('shiori');

        foreach ([403, 419, 429, 500, 503] as $code) {
            $html = view('errors.'.$code)->render();
            $this->assertStringContainsString(__('errors.'.$code.'_title'), $html);
        }
    }

    public function test_error_pages_show_the_bot_avatar(): void
    {
        config(['services.discord.bot_token' => 'test']);
        Http::fake(['*/users/@me' => Http::response(['id' => '561253410591211520', 'avatar' => 'abc123'])]);

        $this->get('/does-not-exist')->assertNotFound()
            ->assertSee('https://cdn.discordapp.com/avatars/561253410591211520/abc123.png?size=128', false)
            ->assertDontSee('>t<', false);
    }

    public function test_error_pages_fall_back_to_the_s_logo_without_discord(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $this->get('/does-not-exist')->assertNotFound()
            ->assertSee('>s</span>', false)
            ->assertSee('data:image/svg+xml', false);
    }
}
