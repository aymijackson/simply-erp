<?php

namespace App\Http\Controllers;

use App\Mail\BusinessEventMail;
use App\Models\ChatConversation;
use App\Models\ChatConversationParticipant;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Internal, org-wide chat (not scoped to a company - the same organisation
 * runs several companies and people routinely need to talk across them).
 * No permission gate: open to any authenticated user, same as Dashboard/
 * Control Center. Real-time via short AJAX polling rather than a
 * websocket server - see memory/project_chat_feature for why.
 */
class ChatController extends BaseController
{
    /** Minutes of session inactivity after which a user is considered offline for email purposes. */
    private const ONLINE_WINDOW_MINUTES = 5;

    public function index()
    {
        return view('chat.index');
    }

    /** Conversation list for the sidebar, polled periodically. */
    public function conversations(Request $r)
    {
        $userId = auth()->id();

        $conversations = ChatConversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', $userId))
            ->with(['participants.user:id,name', 'messages' => fn ($q) => $q->latest('id')->limit(1)->with('sender:id,name')])
            ->get();

        $rows = $conversations->map(function (ChatConversation $c) use ($userId) {
            $myParticipant = $c->participants->firstWhere('user_id', $userId);
            $lastReadId = $myParticipant->last_read_message_id ?? 0;

            $otherParticipants = $c->participants->filter(fn ($p) => $p->user_id !== $userId);

            $displayName = $c->type === 'group'
                ? ($c->name ?: 'Group chat')
                : optional($otherParticipants->first()?->user)->name ?? 'Unknown user';

            $lastMessage = $c->messages->first();

            $unreadCount = ChatMessage::where('conversation_id', $c->id)
                ->where('id', '>', $lastReadId)
                ->where('user_id', '!=', $userId)
                ->count();

            return [
                'id' => $c->id,
                'type' => $c->type,
                'name' => $displayName,
                'participant_count' => $c->participants->count(),
                'last_message' => $lastMessage?->body,
                'last_message_at' => $lastMessage?->created_at?->toIso8601String(),
                'last_message_from' => $lastMessage?->sender?->name,
                'unread_count' => $unreadCount,
            ];
        })->sortByDesc(fn ($row) => $row['last_message_at'] ?? '')->values();

        return response()->json(['conversations' => $rows]);
    }

    /** Messages in a conversation. With after_id: only new messages (for polling). Without: last 50. */
    public function messages(Request $r, ChatConversation $conversation)
    {
        $this->authorizeParticipant($conversation);

        // withTrashed() so a deleted message still renders as a "deleted"
        // placeholder in its original position, rather than leaving a gap
        // or shifting every later message's apparent position.
        $base = $conversation->messages()->withTrashed()->with('sender:id,name');

        if ($r->filled('after_id')) {
            $query = $base->where('id', '>', (int) $r->input('after_id'))->orderBy('id');
        } else {
            $query = $conversation->messages()->withTrashed()->with('sender:id,name')->latest('id')->limit(50);
        }

        $messages = $query->get()->sortBy('id')->values()->map(fn (ChatMessage $m) => [
            'id' => $m->id,
            'body' => $m->trashed() ? null : $m->body,
            'is_deleted' => $m->trashed(),
            'edited_at' => $m->edited_at?->toIso8601String(),
            'user_id' => $m->user_id,
            'sender_name' => $m->sender?->name ?? 'Removed user',
            'is_mine' => $m->user_id === auth()->id(),
            'created_at' => $m->created_at->toIso8601String(),
        ]);

        return response()->json([
            'messages' => $messages,
            'typing_users' => $this->typingUsers($conversation),
            'read_receipts' => $this->readReceipts($conversation),
        ]);
    }

    /** Edit a message's own body - only the original sender may edit it. */
    public function updateMessage(Request $r, ChatConversation $conversation, ChatMessage $message)
    {
        $this->authorizeParticipant($conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_unless($message->user_id === auth()->id(), 403, 'You can only edit your own messages.');
        abort_if($message->trashed(), 422, 'Cannot edit a deleted message.');

        $data = $r->validate(['body' => ['required', 'string', 'max:5000']]);

        $message->update(['body' => $data['body'], 'edited_at' => now()]);

        $this->audit(
            module: 'chat.messages',
            action: 'edited',
            description: 'Edited a chat message.',
            subject: $message,
            meta: ['conversation_id' => $conversation->id],
        );

        return response()->json(['success' => true, 'body' => $message->body, 'edited_at' => $message->edited_at->toIso8601String()]);
    }

    /** Soft-delete a message - only the original sender may delete it. */
    public function destroyMessage(Request $r, ChatConversation $conversation, ChatMessage $message)
    {
        $this->authorizeParticipant($conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_unless($message->user_id === auth()->id(), 403, 'You can only delete your own messages.');

        $message->delete();

        $this->audit(
            module: 'chat.messages',
            action: 'deleted',
            description: 'Deleted a chat message.',
            subject: null,
            meta: ['id' => $message->id, 'conversation_id' => $conversation->id],
        );

        return response()->json(['success' => true]);
    }

    /**
     * Presence ping - not audit-logged. This is ephemeral "is someone
     * typing right now" signal, not a business mutation; auditing it would
     * just flood the audit log with a row every few seconds per active
     * typist for no investigative value.
     */
    public function typing(Request $r, ChatConversation $conversation)
    {
        $this->authorizeParticipant($conversation);

        ChatConversationParticipant::where('conversation_id', $conversation->id)
            ->where('user_id', auth()->id())
            ->update(['typing_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function store(Request $r, ChatConversation $conversation)
    {
        $this->authorizeParticipant($conversation);

        $data = $r->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = DB::transaction(function () use ($conversation, $data) {
            $message = ChatMessage::create([
                'conversation_id' => $conversation->id,
                'user_id' => auth()->id(),
                'body' => $data['body'],
            ]);

            // Sending a message implies you've read everything up to it.
            ChatConversationParticipant::where('conversation_id', $conversation->id)
                ->where('user_id', auth()->id())
                ->update(['last_read_message_id' => $message->id]);

            return $message;
        });

        $this->audit(
            module: 'chat.messages',
            action: 'sent',
            description: 'Sent a chat message.',
            subject: $message,
            meta: ['conversation_id' => $conversation->id],
        );

        $this->notifyParticipants($conversation, $message);

        return response()->json(['message' => [
            'id' => $message->id,
            'body' => $message->body,
            'user_id' => $message->user_id,
            'sender_name' => auth()->user()->name,
            'is_mine' => true,
            'created_at' => $message->created_at->toIso8601String(),
        ]]);
    }

    public function markRead(Request $r, ChatConversation $conversation)
    {
        $this->authorizeParticipant($conversation);

        $latestId = $conversation->messages()->max('id');

        ChatConversationParticipant::where('conversation_id', $conversation->id)
            ->where('user_id', auth()->id())
            ->update(['last_read_message_id' => $latestId]);

        return response()->json(['success' => true]);
    }

    /** Find an existing 1:1 conversation with this user, or create one. */
    public function startDirect(Request $r)
    {
        $data = $r->validate(['user_id' => ['required', 'integer', 'exists:users,id', 'different:'.auth()->id()]]);
        $otherId = (int) $data['user_id'];
        $myId = auth()->id();

        $existing = ChatConversation::where('type', 'direct')
            ->whereHas('participants', fn ($q) => $q->where('user_id', $myId))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $otherId))
            ->get()
            ->first(fn (ChatConversation $c) => $c->participants()->count() === 2);

        if ($existing) {
            return response()->json(['id' => $existing->id]);
        }

        $conversation = DB::transaction(function () use ($myId, $otherId) {
            $conversation = ChatConversation::create(['type' => 'direct', 'created_by' => $myId]);

            foreach ([$myId, $otherId] as $uid) {
                ChatConversationParticipant::create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $uid,
                    'joined_at' => now(),
                ]);
            }

            return $conversation;
        });

        $this->audit(
            module: 'chat.conversations',
            action: 'started_direct',
            description: 'Started a direct chat.',
            subject: $conversation,
            meta: ['other_user_id' => $otherId],
        );

        return response()->json(['id' => $conversation->id]);
    }

    public function startGroup(Request $r)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $myId = auth()->id();
        $participantIds = array_values(array_unique(array_merge([$myId], array_map('intval', $data['user_ids']))));

        $conversation = DB::transaction(function () use ($data, $myId, $participantIds) {
            $conversation = ChatConversation::create([
                'type' => 'group',
                'name' => $data['name'],
                'created_by' => $myId,
            ]);

            foreach ($participantIds as $uid) {
                ChatConversationParticipant::create([
                    'conversation_id' => $conversation->id,
                    'user_id' => $uid,
                    'joined_at' => now(),
                ]);
            }

            return $conversation;
        });

        $this->audit(
            module: 'chat.conversations',
            action: 'started_group',
            description: 'Started a group chat: ' . $conversation->name,
            subject: $conversation,
            meta: ['participant_ids' => $participantIds],
        );

        return response()->json(['id' => $conversation->id]);
    }

    /** User search for the "new chat" / "add to group" pickers - org-wide, not company-restricted. */
    public function usersSelect2(Request $r)
    {
        $q = (string) $r->input('q', '');

        $rows = User::query()
            ->where('id', '!=', auth()->id())
            ->when($q !== '', fn ($query) => $query->where(fn ($qq) => $qq->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn ($u) => ['id' => $u->id, 'text' => $u->name . ' (' . $u->email . ')']);

        return response()->json(['results' => $rows]);
    }

    private function authorizeParticipant(ChatConversation $conversation): void
    {
        abort_unless(
            $conversation->participants()->where('user_id', auth()->id())->exists(),
            404
        );
    }

    /** Other participants who pinged "typing" in the last 4 seconds. */
    private function typingUsers(ChatConversation $conversation): array
    {
        return $conversation->participants()
            ->where('user_id', '!=', auth()->id())
            ->where('typing_at', '>=', now()->subSeconds(4))
            ->with('user:id,name')
            ->get()
            ->pluck('user.name')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Other participants' read position, for a "Seen by ..." label under
     * the sender's own last message - frontend decides who has reached it
     * by comparing last_read_message_id against the latest message id.
     */
    private function readReceipts(ChatConversation $conversation): array
    {
        return $conversation->participants()
            ->where('user_id', '!=', auth()->id())
            ->with('user:id,name')
            ->get()
            ->map(fn ($p) => [
                'user_id' => $p->user_id,
                'name' => $p->user?->name,
                'last_read_message_id' => $p->last_read_message_id,
            ])
            ->values()
            ->all();
    }

    /**
     * In-app bell always; email only when the recipient's session hasn't
     * been active recently (checked via the existing database session
     * store - no new "online" infrastructure needed). Mirrors EventNotifier's
     * resilience rule - a mail failure never breaks sending the message.
     */
    private function notifyParticipants(ChatConversation $conversation, ChatMessage $message): void
    {
        $sender = auth()->user();
        $others = $conversation->participants()->where('user_id', '!=', $sender->id)->with('user:id,name,email')->get();

        if ($others->isEmpty()) {
            return;
        }

        $conversationLabel = $conversation->type === 'group'
            ? ($conversation->name ?: 'Group chat')
            : $sender->name;

        $cutoff = now()->subMinutes(self::ONLINE_WINDOW_MINUTES)->timestamp;

        foreach ($others as $participant) {
            $recipient = $participant->user;
            if (!$recipient) {
                continue;
            }

            NotificationService::send(
                $recipient->id,
                'New message from ' . $sender->name,
                (string) str($message->body)->limit(140),
                'chat',
                'chat_conversation',
                $conversation->id,
            );

            $isOnline = DB::table('sessions')
                ->where('user_id', $recipient->id)
                ->where('last_activity', '>=', $cutoff)
                ->exists();

            if ($isOnline || empty($recipient->email)) {
                continue;
            }

            try {
                Mail::to($recipient->email)->send(new BusinessEventMail([
                    'subject' => 'New message from ' . $sender->name,
                    'heading' => 'New Chat Message',
                    'lines' => ['From' => $sender->name, 'Conversation' => $conversationLabel],
                    'view_url' => url('/admin/chat?open=' . $conversation->id),
                    'view_label' => 'Open Chat',
                ], pdf_company_branding()));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
