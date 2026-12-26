<?php

namespace App\Services;

use App\Models\BotUser;
use App\Models\CreditTransaction;
use App\Models\DashboardUser;
use App\Models\Guild;
use App\Models\MemberLevel;
use App\Models\ModAction;
use App\Models\ModCase;
use App\Models\OwnerMessage;
use App\Models\ServerTag;
use App\Models\StarboardPost;
use App\Models\StreamSubscription;
use App\Models\Tag;
use App\Models\TagGuildBlock;
use App\Models\TagReport;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\TicketType;
use App\Models\UnbanAppeal;
use App\Models\Verification;
use App\Models\WarnRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DataDeletion
{
    public const DELETED_USER = 'Deleted user';

    public const SECTION_COLUMNS = [
        'welcome' => ['welcome_channel', 'welcome_msg'],
        'goodbye' => ['bye_channel', 'bye_msg'],
        'autorole' => ['autorole'],
        'language' => ['language'],
        'botprofile' => ['bot_bio', 'bot_profile', 'bot_name_style'],
        'levels' => ['levels_enabled', 'levelup_enabled', 'levelup_channel', 'levelup_dm', 'slots_enabled'],
        'streams' => ['stream', 'notify', 'stream_msg', 'stream_video_msg', 'stream_end_action'],
        'liverole' => ['live_role', 'live_role_required'],
        'tags' => ['tags_enabled'],
        'moderation' => ['modlog_channel', 'mod_dm'],
        'verification' => ['verify_enabled', 'verify_role', 'verify_channel', 'verify_message_id'],
        'links' => ['link_invites', 'link_scam', 'link_allowlist_enabled', 'link_allowlist', 'link_blocklist', 'link_action', 'link_exempt_roles'],
        'automod' => ['automod_words', 'automod_mentions', 'automod_exempt_roles', 'automod_words_allow', 'automod_words_timeout', 'automod_mention_raid', 'automod_mentions_timeout', 'automod_spam', 'automod_presets', 'automod_presets_allow', 'automod_profile_words', 'automod_message', 'automod_exempt_channels'],
        'raid' => ['raid_enabled', 'raid_joins', 'raid_seconds', 'raid_minutes', 'raid_kick', 'raid_level', 'raid_until', 'min_account_age'],
        'readonly' => ['readonly_threads'],
        'tickets' => ['ticket_category', 'ticket_log_channel', 'ticket_limit', 'ticket_panel_channel', 'ticket_panel_message_id'],
        'starboard' => ['starboard_channel', 'starboard_emoji', 'starboard_threshold'],
    ];

    public function __construct(private Discord $discord) {}

    private function autoMod(): AutoMod
    {
        return app(AutoMod::class);
    }

    /**
     * Resets all of a server's settings: removes the AutoMod rules, the bot's server profile and the
     * ticket panel and verify messages, then deletes the settings, ticket types, warn rules,
     * stream subscriptions and server tags. Logs, tickets and levels are kept.
     */
    public function resetGuild(string $guildId): void
    {
        $row = Guild::query()->find($guildId);
        if ($row) {
            $this->autoMod()->removeAll($row);
            app(BotProfile::class)->reset($row);
            foreach ([[$row->ticket_panel_channel, $row->ticket_panel_message_id], [$row->verify_channel, $row->verify_message_id]] as [$channel, $message]) {
                if ($channel && $message) {
                    rescue(fn () => $this->discord->deleteMessage($channel, $message), report: false);
                }
            }
        }

        DB::transaction(function () use ($guildId) {
            Guild::query()->whereKey($guildId)->delete();
            TicketType::query()->where('guild', $guildId)->delete();
            WarnRule::query()->where('guild', $guildId)->delete();
            StreamSubscription::query()->where('guild', $guildId)->get()->each->delete();
            TagGuildBlock::query()->where('guild', $guildId)->delete();
            ServerTag::query()->where('guild', $guildId)->delete();
        });

        $this->discord->forgetGuildCache($guildId);
    }

    /**
     * Resets one settings section to its defaults and deletes the data that belongs to it,
     * e.g. the ticket types for tickets. Posted messages of the section are deleted on Discord too.
     *
     * @param  string  $guildId
     * @param  string  $section  A key of SECTION_COLUMNS.
     */
    public function resetSection(string $guildId, string $section): void
    {
        $row = Guild::query()->find($guildId);
        if ($row) {
            if ($section === 'botprofile') {
                app(BotProfile::class)->reset($row);
            }
            $message = match ($section) {
                'verification' => [$row->verify_channel, $row->verify_message_id],
                'tickets' => [$row->ticket_panel_channel, $row->ticket_panel_message_id],
                default => [null, null],
            };
            if ($message[0] && $message[1]) {
                rescue(fn () => $this->discord->deleteMessage($message[0], $message[1]), report: false);
            }

            $defaults = (new Guild)->getAttributes();
            foreach (self::SECTION_COLUMNS[$section] as $column) {
                $row->{$column} = $defaults[$column] ?? null;
            }
            $row->save();

            if (in_array($section, ['links', 'automod'], true)) {
                $this->autoMod()->sync($row);
            }
        }

        match ($section) {
            'streams' => StreamSubscription::query()->where('guild', $guildId)->get()->each->delete(),
            'tags' => [
                TagGuildBlock::query()->where('guild', $guildId)->delete(),
                ServerTag::query()->where('guild', $guildId)->delete(),
            ],
            'moderation' => WarnRule::query()->where('guild', $guildId)->delete(),
            'tickets' => TicketType::query()->where('guild', $guildId)->delete(),
            default => null,
        };
    }

    /**
     * Deletes everything Shiori stores about a server, including tickets, cases, levels and events,
     * and makes the bot leave it.
     */
    public function deleteGuild(string $guildId): void
    {
        $this->resetGuild($guildId);

        DB::transaction(function () use ($guildId) {
            TicketMessage::query()->whereIn('ticket_id', Ticket::query()->where('guild', $guildId)->select('id'))->delete();
            Ticket::query()->where('guild', $guildId)->delete();
            UnbanAppeal::query()->where('guild', $guildId)->delete();
            ModCase::query()->where('guild', $guildId)->delete();
            ModAction::query()->where('guild', $guildId)->delete();
            Verification::query()->where('guild', $guildId)->delete();
            MemberLevel::query()->where('guild', $guildId)->delete();
            StarboardPost::query()->where('guild', $guildId)->delete();
            DB::table('guild_event_invites')->whereIn('event_id', DB::table('guild_events')->where('guild', $guildId)->select('id'))->delete();
            DB::table('guild_events')->where('guild', $guildId)->delete();
        });

        $this->discord->leaveGuild($guildId);
    }

    /**
     * Deletes a dashboard user and their data: levels, credits, items, tags, appeals,
     * starboard posts and messages with the bot owner.
     * Tickets, events and server tags are kept for the servers, but without the user's name and ID.
     */
    public function deleteUser(DashboardUser $user): void
    {
        $userId = (string) $user->id;

        StarboardPost::query()->where('author_id', $userId)->whereNotNull('starboard_message_id')->get()
            ->each(fn (StarboardPost $post) => rescue(fn () => $this->discord->deleteMessage($post->starboard_channel_id, $post->starboard_message_id), report: false));

        DB::transaction(function () use ($userId, $user) {
            BotUser::query()->whereKey($userId)->delete();
            MemberLevel::query()->where('user', $userId)->delete();
            CreditTransaction::query()->where('user', $userId)->delete();
            DB::table('user_backgrounds')->where('user', $userId)->delete();
            $tagIds = Tag::query()->where('owner', $userId)->pluck('id');
            TagReport::query()->whereIn('tag_id', $tagIds)->delete();
            TagGuildBlock::query()->whereIn('tag_id', $tagIds)->delete();
            Tag::query()->whereIn('id', $tagIds)->delete();
            TagReport::query()->where('reporter', $userId)->delete();
            Verification::query()->where('user_id', $userId)->delete();
            UnbanAppeal::query()->where('user_id', $userId)->delete();
            StarboardPost::query()->where('author_id', $userId)->delete();
            OwnerMessage::query()->where('user_id', $userId)->delete();
            TicketMessage::query()->where('author_id', $userId)->update([
                'author_id' => '0',
                'author_name' => self::DELETED_USER,
                'author_avatar' => null,
            ]);
            Ticket::query()->where('user_id', $userId)->update(['user_id' => '0', 'user_name' => self::DELETED_USER]);
            Ticket::query()->where('closed_by', $userId)->update(['closed_by' => '0', 'closed_by_name' => self::DELETED_USER]);
            ServerTag::query()->where('created_by', $userId)->update(['created_by' => null]);
            DB::table('guild_events')->where('created_by', $userId)->update(['created_by' => '0']);
            DB::table('guild_event_invites')->where('user_id', $userId)->delete();
            DB::table('guild_event_invites')->where('invited_by', $userId)->update(['invited_by' => '0']);
            DB::table('sessions')->where('user_id', $userId)->delete();
            $user->delete();
        });

        Cache::forget("card:avatar:{$userId}");
        $disk = Storage::disk('local');
        $avatars = array_filter($disk->files(ProfileCardData::AVATAR_DIR), fn (string $file) => str_starts_with(basename($file), "{$userId}-"));
        $disk->delete(array_values($avatars));
    }
}
