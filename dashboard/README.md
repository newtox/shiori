# Shiori Dashboard

Web dashboard for [Shiori](../README.md), built with Laravel, Livewire and Tailwind CSS.

- **Discord login** via OAuth2 (scopes `identify guilds`)
- **Server list** with every server with Shiori you are on. Servers where you are owner, administrator or have "Manage Server" can be configured; on the others you see the member list and the starboard, plus the modlog with Kick Members, Ban Members, Timeout Members or View Audit Log, the unban appeals with Ban Members, and the tickets of the ticket types whose team roles you have. Servers you manage without Shiori get an invite button.
- **Landing page** with features, Premium and invite link, plus live numbers for servers, members with XP and tags
- **Server overview** with member count, streamers, Server Premium status and every module at a glance; every setting has its own page, grouped into General (welcome, goodbye, autorole, language, data), Community (levels, streams, live role, tags) and Moderation & safety (moderation, verification, link filter, AutoMod, anti-raid, tickets). The groups fold in the sidebar and remember their state, and each page can be reset on its own. Members, leaderboard (on servers with levels turned on), starboard, modlog, ticket history and appeals sit above them under Server.
- **Welcome and goodbye messages** with channel picker, placeholders (`&mention`, `&user`, `&server`) and a live preview that looks like Discord
- **Autorole**, limited to roles below Shiori's highest role, same rule as `/autorole`
- **Server language** for everything posted to the whole server, such as ticket and verify buttons, ticket logs and raid alarms
- **Server levels**, **level-up messages** and **tags** per server: server levels are off until an admin turns them on, then members earn server XP for messages and commands; turn level-ups and tags on or off, pick the channel, send level-ups as a DM as well, unblock blocked tags and manage server tags (20 per server, 100 with Server Premium, only on that server, shown by `/tag show` ahead of global tags with the same name)
- **User settings** with their own sidebar: profile card with level, rank and credits and a picker for your background, avatar frame and progress bar, credits with the daily reward, sending credits to a member and recent transactions, handing tags over to someone else, language and embed color (same as `/language` and `/color`, the color is also the dashboard's accent color), Premium, shop, tags and your data
- **Shop** with three categories, backgrounds, avatar frames and progress bars, to buy and switch with a live preview of the card. A starter set of 31 items (some animated) is added on the first start; more are uploaded on the owner page. Cards without a background get a gradient in the user's embed color.
- **Tags**: create, edit and delete your own tags, also as embeds, and buy more tag slots with credits
- **Owner area** for the bot owner, with its own sidebar and an overview with servers, active users, commands and open reports plus every section at a glance: handle reported tags, manage the shop items (images or animated GIFs; items taken out of the shop can no longer be bought but stay with their owners), a users page with the most active users by commands run and a search by name or Discord ID, where each user opens a page to adjust credits and give or take away items, send users direct messages from Shiori, translated with DeepL, and read and answer their replies, block users or servers, and give Server Premium without a purchase, with or without an end date. A shop item with a SKU ID is exclusive: it is sold in the Discord store instead of for credits
- **Profile cards** rendered under `/card/{user}.png`, used by `/profile` in Discord: a PNG, or an animated GIF when an animated item is equipped or the Discord avatar is animated (cached for a few hours, `cards:prune` cleans up)
- **Top.gg webhook** under `/webhooks/topgg` that pays credits for votes
- **Stream notifications**: add Twitch and YouTube channels per server, pick the channel, ping role and message. Twitch uses EventSub webhooks (`/webhooks/twitch`), YouTube uses WebSub (`/webhooks/youtube`). Servers with Server Premium get more streamers, a message and ping role per streamer, filters and an action for when the stream ends.
- **Premium page** in the user settings: what Server Premium includes, the Discord store link and which of your servers have it
- **AutoMod**: everything Discord's AutoMod offers, managed from the dashboard: blocked words with allowed exceptions, mention spam with raid detection, spam content, Discord's word lists (profanity, sexual content, slurs), blocked words in profile names, an optional timeout, exempt roles and channels and a custom notice. Templates add scam phrases, insults or staff impersonation names in any of the 18 languages, and the automatic setup fills in scam phrases and staff names in the server language. Blocked domains from the link filter become a rule too. Rules are created, updated and removed whenever the page is saved or reset, and existing rules that Discord allows only once can be taken over
- **Live role** settings, the role itself is given by the bot
- **Starboard**: channel, the emojis that count (⭐ by default, plus any Unicode emoji or the server's own) and the number of reactions needed, plus the list of posts sorted by date or reactions. Expired Discord image links are refreshed when the list is shown. Members without "Manage Server" see the list too.
- **Moderation**: member list with search and filters, member profiles with level, roles and cases (members without moderation permissions see the list and profiles without cases, timeouts and actions; moderators only get the actions their permissions allow), actions (warn, timeout, kick, ban, unban) that the bot carries out, the modlog with filters, and settings for the modlog channel, DMs and warning levels
- **Protection**: verification page with Cloudflare Turnstile under `/verify/{server}`, link filter with scam lists and a domain check, anti-raid and a minimum account age
- **Tickets**: ticket types with emoji, text and team roles, the button message, and the ticket history with transcripts
- **Unban appeals**: form for banned members under `/appeal/{server}` and a list for the team to accept or reject
- **Automatic setup** on the overview and in the moderation, protection and ticket settings: creates the missing channels, roles and permissions
- **Data**: a server's Data page resets its settings or deletes all its data and removes Shiori (owner only); the Data page in the user settings deletes your own data
- **Info** with links (GitHub, Top.gg, privacy policy, terms, contact), every slash command with its options and a search, read from Discord's application commands, and a system page with the bot's status and the versions of bot and dashboard
- **All 10 bot languages**. For logged-in users, the dashboard language and the bot language are the same setting.

## How it works with the bot

The dashboard reads and writes Shiori's own tables (`guilds`, `users`, `tags`, `member_levels`, `backgrounds` and so on) in the shared MySQL database. The bot reads them fresh on every event and command, so there is no restart and no extra API between the two.

Channels, roles and bot info come straight from the Discord REST API using the bot token. The dashboard also posts messages, creates channels and roles and swaps roles for verification this way.

Actions that need the bot's full logic, such as bans with modlog and DM, are written to `mod_actions`; the bot picks them up within a few seconds.

The dashboard keeps its own logins in `dashboard_users`, because `users` belongs to the bot.

## Translations

One PHP file per area and language under `lang/{locale}/` (`menu`, `login`, `home`, `servers`, `overview`, `guild`, `profile`, `common`, `levels`, `shop`, `tags`, `admin`, `credits`, `leaderboard`, `streams`, `moderation`, `protection`, `tickets`, `setup`, `data`, `starboard`, `info`, `automod`, `automod_templates`), used as `__('guild.welcome_title')`.

The list of languages lives in `config/app.php` under `locales`, together with the matching bot language code. To add a language, add it there, copy `lang/en/` to `lang/{code}/` and translate it. `LocaleTest` checks that every language has every key.

## Tests

```bash
php artisan test
```

The Discord API is faked with `Http::fake()`, so the tests need no token and no network. The image tests need the Imagick extension; the Nix dev shell (`nix develop .#dashboard` from the repository root) brings PHP 8.5 with Imagick and GD.

## Production

The `Dockerfile` builds a production image (PHP 8.5 with Nginx, GD and Imagick, assets compiled, migrations run on start). It is built by GitHub Actions and deployed together with the bot; see [How it works](../README.md#how-it-works) in the main README.
