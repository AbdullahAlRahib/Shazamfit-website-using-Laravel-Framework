<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\ChatBotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    protected ChatBotService $bot;

    public function __construct(ChatBotService $bot)
    {
        $this->bot = $bot;
    }

    /**
     * Get (or create) the current chat session and its recent messages.
     */
    public function open(Request $request)
    {
        $session = $this->currentSession($request);
        $session->update(['customer_unread_count' => 0]);

        $messages = $session->messages()->latest('id')->take(50)->get()->reverse()->values();

        return response()->json([
            'session' => [
                'id'     => $session->id,
                'status' => $session->status,
            ],
            'messages' => $messages->map(fn ($m) => $this->formatMessage($m)),
        ]);
    }

    /**
     * Poll for new messages since a given message id.
     */
    public function poll(Request $request)
    {
        $session = $this->currentSession($request);
        $afterId = (int) $request->query('after_id', 0);

        $messages = $session->messages()->where('id', '>', $afterId)->orderBy('id')->get();

        if ($messages->isNotEmpty()) {
            $session->update(['customer_unread_count' => 0]);
        }

        return response()->json([
            'session' => [
                'id'     => $session->id,
                'status' => $session->status,
            ],
            'messages' => $messages->map(fn ($m) => $this->formatMessage($m)),
        ]);
    }

    /**
     * Customer sends a message. Bot auto-replies unless the session is already live.
     */
    public function send(Request $request)
    {
        $request->validate(['message' => 'required|string|max:1000']);

        $session = $this->currentSession($request);

        $customerMessage = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'customer',
            'message'         => trim($request->message),
        ]);

        $newMessages = [$customerMessage];

        if ($session->status === 'bot') {
            $result = $this->bot->respond($session->fresh(), trim($request->message));
            $botMessage = ChatMessage::create([
                'chat_session_id' => $session->id,
                'sender_type'     => 'bot',
                'message'         => $result['reply'],
            ]);
            $newMessages[] = $botMessage;
        } else {
            // Live with admin — just flag unread for admin side.
            $session->increment('admin_unread_count');
        }

        $session->update(['last_message_at' => now()]);

        return response()->json([
            'session' => [
                'id'     => $session->fresh()->id,
                'status' => $session->fresh()->status,
            ],
            'messages' => collect($newMessages)->map(fn ($m) => $this->formatMessage($m)),
        ]);
    }

    /**
     * Customer clicks "Talk to Admin" — hands the session off to a human.
     */
    public function talkToAdmin(Request $request)
    {
        $session = $this->currentSession($request);
        $session->update(['status' => 'live', 'bot_context' => null]);
        $session->increment('admin_unread_count');

        $systemMessage = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'bot',
            'message'         => 'আপনি এখন আমাদের Admin টিমের সাথে সংযুক্ত। আমাদের একজন প্রতিনিধি শীঘ্রই রিপ্লাই দেবেন। এখন offline থাকলে, মেসেজ রেখে যান — আমরা যত দ্রুত সম্ভব উত্তর দেবো।',
        ]);

        $session->update(['last_message_at' => now()]);

        return response()->json([
            'session' => [
                'id'     => $session->id,
                'status' => $session->status,
            ],
            'messages' => [$this->formatMessage($systemMessage)],
        ]);
    }

    /**
     * Customer clicks "Back to Assistant" — returns a live chat to the bot,
     * so the quick-reply options work again.
     */
    public function backToBot(Request $request)
    {
        $session = $this->currentSession($request);

        if ($session->status === 'live') {
            $session->update(['status' => 'bot', 'bot_context' => null]);
        }

        $systemMessage = ChatMessage::create([
            'chat_session_id' => $session->id,
            'sender_type'     => 'bot',
            'message'         => 'আপনি আবার আমাদের Assistant-এর সাথে কথা বলছেন। নিচের অপশন থেকে বেছে নিন, অথবা আপনার প্রশ্ন লিখুন। Admin-এর সাথে কথা বলতে চাইলে "Talk to Admin" চাপুন।',
        ]);

        $session->update(['last_message_at' => now()]);

        return response()->json([
            'session' => [
                'id'     => $session->id,
                'status' => $session->fresh()->status,
            ],
            'messages' => [$this->formatMessage($systemMessage)],
        ]);
    }

    protected function formatMessage(ChatMessage $message): array
    {
        return [
            'id'          => $message->id,
            'sender_type' => $message->sender_type,
            'message'     => $message->message,
            'time'        => $message->created_at->format('h:i A'),
        ];
    }

    protected function currentSession(Request $request): ChatSession
    {
        if (Auth::check()) {
            $session = ChatSession::where('user_id', Auth::id())
                ->where('status', '!=', 'resolved')
                ->latest()
                ->first();

            if (!$session) {
                $session = ChatSession::create([
                    'user_id' => Auth::id(),
                    'status'  => 'bot',
                ]);
            }

            return $session;
        }

        $token = $request->cookie('szf_chat_guest');
        if (!$token) {
            $token = (string) Str::uuid();
        }

        $session = ChatSession::where('guest_token', $token)
            ->where('status', '!=', 'resolved')
            ->latest()
            ->first();

        if (!$session) {
            $session = ChatSession::create([
                'guest_token' => $token,
                'status'      => 'bot',
            ]);
        }

        Cookie::queue(Cookie::make('szf_chat_guest', $token, 60 * 24 * 365));

        return $session;
    }
}
