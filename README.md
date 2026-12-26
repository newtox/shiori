[![CC BY-NC-SA 4.0][cc-by-nc-sa-shield]][cc-by-nc-sa]

This work is licensed under a
[Creative Commons Attribution-NonCommercial-ShareAlike 4.0 International License][cc-by-nc-sa].

[![CC BY-NC-SA 4.0][cc-by-nc-sa-image]][cc-by-nc-sa]

[cc-by-nc-sa]: http://creativecommons.org/licenses/by-nc-sa/4.0/
[cc-by-nc-sa-image]: https://licensebuttons.net/l/by-nc-sa/4.0/88x31.png
[cc-by-nc-sa-shield]: https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-lightgrey.svg

# Shiori

A Discord bot written in Dart with [`nyxx`](https://pub.dev/packages/nyxx) and `nyxx_commands`, plus a web dashboard to configure it.

| Part | Folder | Stack |
| --- | --- | --- |
| Bot | `bot/` | Dart, nyxx, MySQL |
| Dashboard | [`dashboard/`](dashboard/README.md) | Laravel, Livewire, Tailwind |

Both share the same MySQL database. Whatever you change in the dashboard (welcome and goodbye messages, autorole, level-up messages, tags, language, embed color) is picked up by the bot right away.

## Features

- **Roleplay, image and fun commands** like `/roleplay` or `/8ball`
- **Generators**: `/generate password`, `/generate hex` (like `openssl rand -hex`) and `/generate color` with a preview
- **Server setup** in Discord (`/announcements`, `/autorole`) and in the dashboard: welcome and goodbye messages, autorole, level-up messages in a channel and as a DM, and a server language for messages to the whole server; every setting has its own page in the dashboard
- **Automatic setup** in the dashboard or with `/setup` in Discord: creates the channels, roles and permissions for tickets, moderation, protection and verification in one go
- **Events** in Discord and in the dashboard: `/event setup` creates an event with its own role and a category with an info channel where only the organizer and an optional team role can write, a chat and a voice channel; `/event invite` sends members a DM where they join or decline with a button and get the role; the dashboard shows who joined, and `/event end` deletes everything again
- **Data control**: server admins can reset all settings, the server owner can delete all data and remove Shiori, and users can delete their own data
- **Levels**: a global level that grows through commands and, once a server turns levels on, a separate server level for messages and commands, plus `/leaderboard` for the server
- **Credits and shop**: `/daily`, `/credits` for the balance, streak and recent activity, credits for level-ups and Top.gg votes, backgrounds, avatar frames and progress bars for the profile card to buy with `/shop` and switch with `/background`, `/frame` and `/bar` or on the dashboard profile, some of them animated and some only sold in their season; `/pay` sends credits to another member; `/slots` is a slot machine for credits
- **Profile cards**: `/profile` shows level, rank and credits as an image with the chosen background, avatar frame and progress bar; with an animated item or an animated Discord avatar the card is a GIF
- **Tags**: global custom commands with `/tag`, also as embeds, reportable and blockable per server, plus server tags that admins create in the dashboard and that `/tag show` prefers on their server. Everyone gets 10 tags; `/tag slots` or the Tags page in the dashboard sells 5 more for 1,000 credits, up to 250
- **Starboard**: messages with enough reactions of a chosen emoji are reposted to a starboard channel, and every member can browse them in the dashboard
- **Dashboard for members**: members without "Manage Server" can open the member list with profiles and the starboard of their servers
- **Stream notifications** for Twitch and YouTube: a message with role ping when a streamer goes live or uploads a video
- **Live role**: members who stream on Discord get a role while they are live
- **Moderation**: `/mod warn`, `timeout`, `untimeout`, `kick`, `ban` (also temporary), `unban` and `clear`, `/lock` to lock or unlock up to 25 channels at once for `@everyone` (sending, threads, reactions, files or links), numbered cases in a modlog channel, DMs to members, automatic actions after a number of warnings, and bans, kicks and timeouts done in Discord or by other bots are logged too
- **Protection**: verification of new members with a captcha in the dashboard, a link filter against invites to other servers, scam links and blocked domains (or only allowed ones), Discord AutoMod rules for blocked domains, blocked words, mention spam, spam content, Discord's word lists and profile names, anti-raid that raises the verification level and kicks new joins, a minimum account age, and read-only channels where threads are blocked too
- **Tickets and unban appeals**: ticket types with their own button, text and team roles, private ticket channels, `/ticket close`, `add` and `remove`, transcripts saved on close and shown in the dashboard, and a dashboard page where banned members can ask to be unbanned
- **Server Premium**, a Discord subscription for one server: more streamers, a custom channel, message and ping role per streamer, game and title filters, a separate choice per streamer for what happens to the notification when the stream ends, 100 server tags instead of 20, and an own profile picture, banner, bio and name style (font, effect and up to five colours) for Shiori on that server. Discord only offers name styles officially with Nitro, so they may stop working
- **Exclusive items**: backgrounds, frames and bars that are only sold in the Discord store, purely cosmetic

## Usage

Shiori uses slash commands. Type `/` in Discord to see all of them, for example `/ping` to check whether the bot is online, `/profile` for your profile card or `/tag show` to use a tag.

## How it works

On every push to `main`, a GitHub Action runs the dashboard tests and checks the bot's code with `dart analyze`, and then builds two Docker images, one for the bot and one for the dashboard, and publishes them to the GitHub Container Registry. The server runs the bot, the dashboard and a scheduler from these images. Both share one MySQL database; secrets are never part of the images.

Both images carry their commit and build time. The bot writes its status (commit, uptime, ping, servers, memory) to the database once a minute, and the dashboard shows it together with its own version under Info → System. Shop items (backgrounds, avatar frames and progress bars) are stored as files next to the dashboard.

### Environment variables

The stack takes its settings from the variables in [`stack.env.example`](stack.env.example) and passes them on to the bot, the dashboard and the scheduler. Settings both use, like the tag limits, are read from one variable, so they always match.

| Variable | Default | Description |
| --- | --- | --- |
| `APP_URL` | – | Required. Public address of the dashboard, also used for links the bot posts |
| `APP_KEY` | – | Required. Encrypts sessions and cookies |
| `APP_LOCALE` | `en` | Dashboard language for guests whose browser language isn't offered |
| `DISCORD_CLIENT_ID` / `DISCORD_CLIENT_SECRET` | – | Required. OAuth2 app for signing in to the dashboard; its redirects must contain `APP_URL/auth/discord/callback` |
| `DISCORD_BOT_TOKEN` | – | Required. Bot token, used by the bot and by the dashboard for Discord requests |
| `DB_HOST` / `DB_PORT` | `host.docker.internal` / `3306` | MySQL server |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `shiori` / – / – | Database and its login |
| `OWNER_ID` | – | Required. Discord ID of the bot owner, who gets `/system` and the owner area of the dashboard |
| `CURRENCY` | `Credits` | Name of the currency |
| `CONTACT_EMAIL` | `justin.lys26@gmail.com` | Contact address on the info page |
| `SUPPORT_INVITE` | – | Invite link of the support server, shown as a button in `/invite`, on the info page and under owner messages |
| `DEEPL_API_KEY` | – | Translates owner messages, see [Messages to users](#messages-to-users). A free key (ending in `:fx`) is enough |
| `TAG_REPORT_CHANNEL` | – | Channel that gets reported tags, empty to turn reports off |
| `LOG_CHANNEL` | Shiori's log channel | Channel for the bot's log, e.g. when it joins or leaves a server |
| `TOPGG_WEBHOOK_SECRET` | – | Secret of the Top.gg webhook that pays vote rewards |
| `TOPGG_TOKEN` | – | Top.gg API token for the command list and the server count |
| `TOPGG_VOTE_REWARD` | `200` | Credits per vote |
| `DAILY_REWARD` / `DAILY_STREAK_BONUS` | `100` / `10` | Credits for `/daily` and the bonus per day of the streak |
| `LEVELUP_REWARD` | `25` | Credits per new global level, multiplied by the level |
| `XP_COOLDOWN` | `60` | Seconds until a member can earn XP again |
| `XP_MIN` / `XP_MAX` | `15` / `25` | XP per message, chosen at random in this range |
| `TAG_FREE_LIMIT` | `10` | Tags everyone can create for free |
| `TAG_SLOT_SIZE` / `TAG_SLOT_PRICE` | `5` / `1000` | Extra tag slots per purchase and their price in credits |
| `TAG_MAX_LIMIT` | `250` | Most tags anyone can have |
| `TAG_IMAGE_HOSTS` | `cdn.discordapp.com,media.discordapp.net,i.imgur.com` | Hosts allowed for images in tag embeds, comma separated |
| `PREMIUM_GUILDS` | – | Server IDs that always have Server Premium, comma separated |
| `PREMIUM_GUILD_SKUS` | – | SKU IDs of the Server Premium subscription in Discord, comma separated |
| `STREAM_WEBHOOK_SECRET` | – | Secret for the Twitch and YouTube webhooks, at least 10 characters. Without it stream notifications are off |
| `TWITCH_CLIENT_ID` / `TWITCH_CLIENT_SECRET` | – | Twitch app for live notifications |
| `YOUTUBE_API_KEY` | – | YouTube API key. Needed to add channels by @handle and to tell live streams from uploads |
| `STREAMS_FREE_LIMIT` / `STREAMS_PREMIUM_LIMIT` | `5` / `50` | Streamers per server without and with Server Premium |
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | – | Cloudflare Turnstile for the captcha on the verification page |

### Permissions

Shiori is added to servers with the scopes `bot` and `applications.commands` and these permissions: View Channels, Send Messages, Embed Links, Attach Files, Read Message History, Mention Everyone, Manage Messages, Manage Channels, Manage Roles, Manage Server, View Audit Log, Kick Members, Ban Members and Timeout Members. Mention Everyone is only used so that ticket team roles and stream ping roles are pinged even when they are not mentionable; Shiori never pings `@everyone` or `@here`.

### Premium and votes

- Server Premium is a Discord guild subscription. Whoever buys it picks the server in Discord, and Server Premium applies to that server. The bot owner can also give Server Premium on the **Premium** page of the owner area, without an end date or until a chosen day.
- Exclusive shop items are sold in the Discord store and can't be bought with credits. The dashboard and `/shop` link to the store, and Shiori gives the item to the buyer as soon as Discord reports the purchase.
- Seasonal shop items are only in the shop during their season, which repeats every year (dates in UTC): Easter 15 Mar–30 Apr, summer June–August, Halloween 1 Oct–7 Nov and Christmas 1 Dec–6 Jan. Whoever bought one keeps it and can use it all year. The bot owner sets or removes the season of any item on the owner page under **Shop**.
- Voting on Top.gg gives credits (200 by default, doubled on weekends). `/vote` links to the vote page and shows when a user can vote again.
- With `TOPGG_TOKEN` set, Shiori sends her slash commands to the Top.gg commands tab after every start and her server count every 30 minutes. `/system` stays off that list.
- The Premium page of the user settings lists the servers someone manages and whether Server Premium is active there.

### Automatic setup

The server overview and `/setup` in Discord have an automatic setup, and the Moderation, Verification and Tickets pages have one for their own area. Pick the team roles and the areas, and Shiori creates what is missing: a private `#mod-log`, a `Tickets` category with `#tickets` and a private `#ticket-log`, a `Support` ticket type and the ticket buttons, the link filter, anti-raid and blocked threads in read-only channels, and for verification an `Unverified` role with a `#verify` channel that hides every other channel from that role. Channels and roles that are already set or have the same name are reused. It needs **Manage Channels** and **Manage Roles**.

Messages for the whole server (ticket and verify buttons, ticket logs, raid alarms, automatic reasons) use the server language from the Language page. It is taken from the dashboard language of whoever first saves a setting and can be changed there.

### Resetting and deleting data

- Every server has a **Data** page under General. Anyone who can manage the server can reset all settings: modules are turned off, ticket types, warning rules, followed creators, blocked tags and server tags are removed, and the ticket and verify messages are deleted. Levels, cases, tickets and appeals stay.
- Every settings page can also be reset on its own with the button at the bottom of the page.
- Only the server owner can delete all data of the server (settings, levels, cases, tickets with transcripts, appeals, verifications, starboard posts and Shiori's AutoMod rules). Shiori then leaves the server.
- When Shiori is removed from a server, its data is kept for 30 days. If she is added again before that, everything is still there; otherwise it is deleted. Server levels stay. Her own profile picture and banner have to be uploaded again, because Discord forgets them.
- Users can delete their own data on the Data page of their user settings. Their starboard posts and messages with the bot owner are removed, their ticket messages are kept without name, ID and avatar; moderation cases and purchase records stay.

### Slots

`/slots bet` spins three reels for 10 to 10,000 credits, `/slots` alone shows the payout table. Three of a kind pay 8× (🍒) up to 500× (7️⃣), two of a kind return the bet. On average about 93 % of the bets come back, so slots slowly take credits out of the economy. Every member can spin once every five seconds. Credits cannot be bought with real money, so slots are play money only. Server admins can turn slots off on the Levels page of the dashboard.

### Blacklist

The bot owner manages the blacklist on the dashboard's owner page. Blocked users get an error for every command, earn no XP, cannot open tickets and cannot log in to the dashboard. Shiori leaves blocked servers right away and whenever she is invited again. The bot reloads the list once a minute.

### Credits and items

The bot owner can add or remove credits and give or take away shop items, in Discord with `/system credits`, `/system give-item` and `/system take-item` or on the dashboard's owner page under **Users**, where you pick someone from the list or search by name or Discord ID. The balance never drops below 0; items that are taken away are unequipped. Retired and exclusive items can be given too. Every change shows up in the user's `/credits` history. `/system active-users` and that list show the users who run the most commands.

### Messages to users

The bot owner can send users a direct message from Shiori, in Discord with `/system message` or on the dashboard's owner page under **Messages**. In Discord you pick the user with @ or paste their ID, then write the text in a window that allows several lines. On the dashboard you search by name, like for event invites, or paste a Discord ID, and can send to up to 25 users at once. A user's page also has a button that opens the form with them already added. Messages can be up to 2,000 characters long.

Both ways go through the dashboard, so the messages look the same. With `DEEPL_API_KEY` set (a free DeepL API key is enough), a message in another language than the one the user picked for Shiori is translated: the embed shows the translation first and the original below it. Everything else in the embed, like the title and the buttons, is in the user's language too. Without a key, or if DeepL doesn't offer the language, the original arrives alone. Users whose DMs are closed or who share no server with Shiori are reported back.

Users answer with the **Reply** button under the message, up to 5 replies an hour, and only after the owner wrote to them. The reply reaches the owner as a direct message, translated into the owner's language, with a button to answer right away and a link to the conversation. On the **Messages** page the dashboard lists all conversations with unread replies; each one opens the whole history with translations and originals and a field to answer.

### Moderation

For moderation, Shiori needs the permissions **Kick Members**, **Ban Members**, **Moderate Members** and **View Audit Log**. New invites ask for them; on servers where Shiori already is, give them to her role. Her role has to be above the roles of the members it should moderate.

Actions in the dashboard are handed to the bot and carried out within a few seconds, so DMs, modlog and warning levels work the same as with `/mod`.

### Protection

- Verification gives new members a role and sends them a link to the dashboard's verification page by DM. There they log in with Discord and solve a captcha. Set up the role in Discord so that it only sees one channel, or let the automatic setup create the role and the channel and hide everything else from it; the dashboard can post a message with a button there. While verification is on, Shiori also hides every newly created channel from the role, unless it already inherits that from its category or keeps everyone out anyway. The captcha is [Cloudflare Turnstile](https://www.cloudflare.com/application-services/products/turnstile/); after solving it, the role is removed and the autorole is given instead.
- Discord still lets members create threads in a channel where they can't send messages. With read-only channels turned on, Shiori also denies `@everyone` creating threads and sending messages in threads wherever `@everyone` can't send messages, including new channels and channels that become read-only later. Reactions and explicitly allowed threads stay as they are.
- Shiori needs **Manage Roles** for verification, **Manage Messages** for the link filter, **Kick Members** for anti-raid and the minimum account age, and **Manage Server** to raise the verification level during a raid. Its role has to be above the verification role.
- Blocked domains and everything on the AutoMod page are Discord AutoMod rules that Shiori creates when you save the Link filter or AutoMod page; Discord blocks those messages before they appear and reports them in the modlog channel. This needs **Manage Server**. If Discord refuses a rule, the dashboard says so, and Shiori keeps deleting messages with blocked domains itself.
- Scam links are checked against [DSP Scam Links](https://github.com/Discord-AntiScam/scam-links) and [discord-phishing-links](https://github.com/nikolaischunk/discord-phishing-links), reloaded every six hours. The dashboard can check a single domain against them. Roles can be excluded from the link filter.

### Starboard and members

- On the Starboard page, pick a channel, the emojis that count (⭐ by default, up to ten, any Unicode emoji or the server's own) and how many reactions a message needs. Every person counts once per message, whichever of the emojis they use; reactions from the author and from bots don't count. The first emoji is shown on the post. When the count drops below the threshold again or the message is deleted, the post is removed from the starboard. Messages from NSFW channels only go to an NSFW starboard channel.
- Shiori needs **View Channel**, **Send Messages**, **Embed Links** and **Read Message History** in the starboard channel and in the channels she watches.
- Members without "Manage Server" see the servers with Shiori they are on. They get the member list and profiles with roles, levels and join date, plus the leaderboard and the starboard; cases, timeouts and moderation actions stay hidden from them.
- Moderators don't need "Manage Server": with **Kick Members**, **Ban Members**, **Timeout Members** or **View Audit Log** they see the modlog and the cases in member profiles, and the profile only offers the actions their permissions allow. **Ban Members** opens the unban appeals. The ticket history shows the tickets of every ticket type whose team roles they have.

### Tickets

- In the server settings under Tickets, pick a category for the ticket channels, a log channel and the channel for the buttons, add ticket types and post the buttons.
- Shiori needs **Manage Channels** to create and delete ticket channels, **Manage Roles** for their permissions, **Read Message History** for the transcript and **Attach Files** to post it in the log channel.
- When a ticket is closed, up to 2000 messages are saved and shown under Tickets in the dashboard; the log channel gets the transcript as a text file.
- Texts in the ticket channel (welcome, close button, closing message) and the log use the server language.
- A ticket channel deleted by hand closes its ticket, but without a transcript, because Discord deletes the messages with the channel. Close tickets with the button or `/ticket close` to keep them.
- Banned members find the appeal form on the dashboard. With appeals turned on, ban DMs contain the link. Accepting an appeal unbans the member through the bot.

### Events

- `/event setup` or the Events page of the dashboard creates an event with its own role and a category with `#info`, `#chat` and one to five voice channels. Only the participants, the organizer and an optional team role see them; in `#info` only the organizer and the team can write.
- `/event invite` or the dashboard sends members a DM with **Join** and **Decline**. Joining gives the event role and posts a short note in the event's chat; declining takes the role away again.
- `/event end` or the dashboard deletes the role, the category and the channels. Shiori needs **Manage Roles** and **Manage Channels** for events.

### Stream notifications

- Twitch reports streams through EventSub and YouTube reports new videos and streams through WebSub, both right away and straight to the dashboard. Every message is signed, so the dashboard only accepts the ones that really come from Twitch or YouTube.
- Every five minutes a scheduler also checks whether followed streamers are live and catches up on anything missed, every two minutes it posts scheduled YouTube streams when they start, and every hour it renews the YouTube subscriptions and repairs Twitch subscriptions that got lost.
- YouTube channels can be added by link, `@handle` or channel ID, Twitch channels by name or link. Shiori tells videos and live streams apart, and each followed creator can get live notifications, video notifications or both.
- What happens to a Twitch notification when the stream ends (keep it, add the duration and VOD link, or delete it) is set for the whole server on the Streams page. With Server Premium, each streamer can have its own choice.
- The live role uses Discord's presence updates to see who is streaming.

## Code structure

The bot lives in `bot/lib`:

- `commands/`: one file per command or command group. These files only hold option descriptions, converters and the command definitions; every function they use lives in `services/` or `utils/`
- `models/`: data classes such as `Tag`, `ModCase` or the economy results
- `services/`: the logic behind the commands and the event handlers, for example levels, moderation, protection, tickets, premium, the live role, the starboard and the status heartbeat; `events.dart` registers the commands and handlers
- `utils/`: shared helpers: `config.dart` for every setting from the environment, `database.dart` for the connection and translated texts, `reply.dart` for command replies, and the translations in `languages.yaml`

The dashboard is a Laravel app with Livewire in `dashboard/`:

- `routes/web.php`: every page and webhook URL; `routes/console.php`: the scheduled stream commands (`streams:sync` every five minutes, `streams:check-upcoming` every two minutes, `streams:maintain` hourly)
- `app/Http/Controllers/`: plain pages and webhooks, for example `ServerController` (overview, members, modlog, tickets, data), `InfoController` (info, commands, system), `VerifyController`, `AppealController` and the `TwitchWebhookController`, `YouTubeWebhookController` and `TopggWebhookController`
- `app/Livewire/`: the interactive parts. `GuildSettings` holds every settings section of a server, with the properties, rules and saved fields of each area in a trait under `Concerns/GuildSettings/` and one view per section in `resources/views/livewire/guild-settings/`; smaller components such as `StreamList`, `TicketTypes`, `WarnRules`, `AutoSetup`, `AppealList`, `ServerData` and `DeleteAccount` sit inside the pages
- `app/Services/`: the logic behind them. `Discord` wraps every call to the Discord API, `GuildAccess` decides who may manage a server, `AutoSetup` and `SetupMessages` create channels and post the ticket and verify messages, `DataDeletion` resets and deletes data, and `Streams/` handles Twitch and YouTube (`Twitch`, `YouTube`, `SourceManager` for following and webhooks, `Announcer` for the messages and the live status)
- `app/Models/`: one model per table, most of them shared with the bot; `database/migrations/` creates the tables
- `app/Support/`: small helpers such as `BotLocale`, `DomainList` or `Timezone`, plus `Navigation`, which builds the sidebar for servers, user settings and info, and `CommandCatalog` for the command list
- `resources/views/`: Blade templates, with the Livewire views in `livewire/` and the server pages in `servers/`
- `lang/<locale>/`: one file per area (`guild`, `tickets`, `setup`, `data`, …) in all 18 languages
- `tests/Feature/`: one test file per area

The bot and the dashboard share the MySQL database. The dashboard writes settings and queues moderation actions in `mod_actions`; the bot reads them and does everything that needs a live gateway connection.

Every Dart file is ordered the same way: imports, then constants and top-level variables, then private functions and getters, then public functions and getters, then commands, with the exported command or `setup…Handler` function last. All of `bin/` and `lib/` is formatted with `dart format`. Subcommands of a group are private (`_warn`) and listed before the group (`mod`) that uses them.

## Contributing

Bug reports and ideas are welcome as issues. If you want to change something yourself:

1. Fork the repository
2. Create a branch: `git checkout -b feature/your-feature`
3. Commit your changes: `git commit -m 'Add your feature'`
4. Push the branch: `git push origin feature/your-feature`
5. Open a pull request

For bigger changes, please open an issue first so we can talk about it.

## License

This project is licensed under the **Creative Commons Attribution-NonCommercial-ShareAlike (CC BY-NC-SA)** License.

- **License**: [CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)

By contributing, you agree that your contributions will be licensed under the same license.

## Contact

Have questions or found a bug?
- Open an issue on GitHub
- Or reach out to me at [justin.lys26@gmail.com](mailto:justin.lys26@gmail.com)
