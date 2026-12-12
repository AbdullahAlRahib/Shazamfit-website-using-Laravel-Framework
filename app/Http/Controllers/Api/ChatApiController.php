<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\ChatBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Support chat for the mobile app. Same flow as the website widget:
 * the bot answers first, "Talk to Admin" switches the chat to live,
 * and admin replies (written in the admin panel) are picked up by polling.
 */
class ChatApiController extends Controller
{
    public function __construct(protected ChatBotService $bot)
    {
    }

    /** Opens (or creates) the customer's current chat and returns the last 50 messages. */
    public function open(Request $request): JsonResponse
    {
        $session = $this->currentSession($request);
        $session->update(['customer_unread_count' => 0]);

        $messages = ChatMessage::where('chat_session_id', $session->id)
            ->latest('id')->take(50)->get()->reverse()->values();

        return $this->payload($session, $messages);
    }

    /** New messages after the given id (the app asks every 3 seconds). */
    public function poll(Request $request): JsonResponse
    {
        $session = $this->currentSession($request);
        $afterId = (int) $request->query('after_id', 0);

        $messages = ChatMessage::where('chat_session_id', $session->id)
            ->where('id', '>', $afterId)->orderBy('id')->get();

        if ($messages->isNotEmpty()) {
            $session->update(['customer_unread_count' => 0]);
        }

        return $this->payload($session, $messages);
    }

    public function send(Request $request): JsonResponse
    {
        $request->validate(['message' => ['required', 'string', 'max:1000']]);

        $session = $this->currentSession($request);
        $text    = trim($request->message);

        $new = [ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'customer',
            'message'         => $text,
        ])];

        if ($session->status === 'bot') {
            $result = $this->bot->respond($session->fresh(), $text);

            $new[] = ChatMessage::create([
                'chat_session_id' => $session->id,
                'sender_type'     => 'bot',
                'message'         => $result['reply'],
            ]);
        } else {
            $session->increment('admin_unread_count');
        }

        $session->update(['last_message_at' => now()]);

        return $this->payload($session->fresh(), collect($new));
    }

    /** Hands the chat over from the bot to a human admin. */
    public function talkToAdmin(Request $request): JsonResponse
    {
        $session = $this->currentSession($request);
        $session->update(['status' => 'live', 'bot_context' => null]);
        $session->increment('admin_unread_count');

        $note = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'bot',
            'message'         => 'আপনি এখন আমাদের Admin টিমের সাথে সংযুক্ত। আমাদের একজন প্রতিনিধি শীঘ্রই রিপ্লাই দেবেন। এখন offline থাকলে, মেসেজ রেখে যান — আমরা যত দ্রুত সম্ভব উত্তর দেবো।',
        ]);

        $session->update(['last_message_at' => now()]);

        return $this->payload($session->fresh(), collect([$note]));
    }

    /** Returns the chat from the live admin to the bot, so the customer can use the options again. */
    public function backToBot(Request $request): JsonResponse
    {
        $session = $this->currentSession($request);

        if ($session->status === 'live') {
            $session->update(['status' => 'bot', 'bot_context' => null]);
        }

        $note = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'bot',
            'message'         => 'আপনি আবার আমাদের Assistant-এর সাথে কথা বলছেন। নিচের অপশন থেকে বেছে নিন, অথবা আপনার প্রশ্ন লিখুন। Admin-এর সাথে কথা বলতে চাইলে "Talk to Admin" চাপুন।',
        ]);

        $session->update(['last_message_at' => now()]);

        return $this->payload($session->fresh(), collect([$note]));
    }

    // ---------------------------------------------------------------- helpers

    private function currentSession(Request $request): ChatSession
    {
        $userId = $request->user()->id;

        return ChatSession::where('user_id', $userId)->where('status', '!=', 'resolved')->latest()->first()
            ?? ChatSession::create(['user_id' => $userId, 'status' => 'bot']);
    }

    private function payload(ChatSession $session, $messages): JsonResponse
    {
        return response()->json([
            'session'  => ['id' => $session->id, 'status' => $session->status],
            'messages' => $messages->map(fn ($m) => [
                'id'          => $m->id,
                'sender_type' => $m->sender_type,
                'message'     => $m->message,
                'time'        => $m->created_at->format('h:i A'),
            ])->values(),
        ]);
    }
}
