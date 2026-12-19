<?php

namespace App\Http\Controllers;

use App\Models\BlacklistEntry;
use App\Services\OwnerMessenger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class BotMessageController extends Controller
{
    public const REPLIES_PER_HOUR = 5;

    /**
     * Passes on a message the bot received: from the owner to a user (/system message or the answer button),
     * or a user's reply to the owner. Only accepts signed requests that are at most BotSetupController::MAX_AGE
     * seconds old. Replies are only accepted from users the owner wrote to, at most REPLIES_PER_HOUR an hour.
     */
    public function __invoke(Request $request, OwnerMessenger $messenger): JsonResponse
    {
        abort_unless(BotSetupController::validSignature($request), 401);

        $data = $request->validate([
            'time' => ['required', 'integer'],
            'direction' => ['required', Rule::in(['to_user', 'to_owner'])],
            'user' => ['required', 'string', 'regex:/^\d{15,22}$/'],
            'user_name' => ['required_if:direction,to_owner', 'nullable', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:'.OwnerMessenger::MAX_LENGTH],
        ]);
        abort_if(abs(time() - $data['time']) > BotSetupController::MAX_AGE, 401);

        if ($data['direction'] === 'to_user') {
            return response()->json(['delivered' => $messenger->send([$data['user']], $data['text']) === []]);
        }

        if (! $messenger->hasConversation($data['user']) || BlacklistEntry::userBlocked($data['user'])) {
            return response()->json(['error' => 'not_allowed'], 403);
        }
        $key = 'owner-reply:'.$data['user'];
        if (RateLimiter::tooManyAttempts($key, self::REPLIES_PER_HOUR)) {
            return response()->json(['error' => 'too_many'], 429);
        }
        RateLimiter::hit($key, 3600);
        $messenger->receive($data['user'], $data['user_name'], $data['text']);

        return response()->json(['delivered' => true]);
    }
}
