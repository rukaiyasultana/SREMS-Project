<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MessagingController extends Controller
{
    private function isAdmin(Request $request): bool
    {
        return strtolower((string) $request->user()->role) === 'admin';
    }

    private function isCustomer(Request $request): bool
    {
        return strtolower((string) $request->user()->role) === 'user';
    }

    /**
     * Customer: View their own conversation.
     */
    public function customerConversation(Request $request)
    {
        if (! $this->isCustomer($request)) {
            return response()->json([
                'message' => 'Only customer accounts can access customer messaging.',
            ], 403);
        }

        $customerId = $request->user()->id;

        $conversation = Conversation::query()
            ->where('customer_id', $customerId)
            ->first();

        if (! $conversation) {
            return response()->json([
                'conversation' => null,
            ]);
        }

        // Mark incoming Admin messages as read.
        $conversation->messages()
            ->where('sender_id', '!=', $customerId)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);

        $conversation->load([
            'messages' => function ($query) {
                $query->orderBy('id')
                    ->with('sender:id,name,role');
            },
        ]);

        return response()->json([
            'conversation' => $conversation,
        ]);
    }

    /**
     * Customer: Send a message.
     * Creates the conversation automatically on the first message.
     */
    public function customerSend(Request $request)
    {
        if (! $this->isCustomer($request)) {
            return response()->json([
                'message' => 'Only customer accounts can send customer messages.',
            ], 403);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $customer = $request->user();

        $message = DB::transaction(function () use ($customer, $validated) {
            // Serialize first-conversation creation for this customer.
            User::query()
                ->whereKey($customer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $conversation = Conversation::query()
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if (! $conversation) {
                $conversation = Conversation::create([
                    'customer_id' => $customer->id,
                ]);
            }

            $message = $conversation->messages()->create([
                'sender_id' => $customer->id,
                'body' => $validated['body'],
            ]);

            $conversation->update([
                'last_message_at' => $message->created_at,
            ]);

            return $message->load('sender:id,name,role');
        });

        return response()->json([
            'message' => $message,
        ], 201);
    }

    /**
     * Admin only: View all customer conversations.
     */
    public function adminIndex(Request $request)
    {
        if (! $this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can view customer conversations.',
            ], 403);
        }

        $conversations = Conversation::query()
            ->with([
                'customer:id,name,email',
                'messages' => function ($query) {
                    $query->latest('id')
                        ->limit(1)
                        ->with('sender:id,name,role');
                },
            ])
            ->withCount([
                'messages as unread_count' => function ($query) {
                    $query->whereColumn(
                        'messages.sender_id',
                        'conversations.customer_id'
                    )->whereNull('messages.read_at');
                },
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($conversations);
    }

    /**
     * Admin only: View a specific customer's conversation.
     */
    public function adminShow(Request $request, Conversation $conversation)
    {
        if (! $this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can view customer conversations.',
            ], 403);
        }

        // Mark incoming customer messages as read.
        $conversation->messages()
            ->where('sender_id', $conversation->customer_id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);

        $conversation->load([
            'customer:id,name,email',
            'messages' => function ($query) {
                $query->orderBy('id')
                    ->with('sender:id,name,role');
            },
        ]);

        return response()->json([
            'conversation' => $conversation,
        ]);
    }

    /**
     * Admin only: Reply to a customer.
     */
    public function adminReply(Request $request, Conversation $conversation)
    {
        if (! $this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can reply to customer conversations.',
            ], 403);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = DB::transaction(function () use ($request, $conversation, $validated) {
            $lockedConversation = Conversation::query()
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $message = $lockedConversation->messages()->create([
                'sender_id' => $request->user()->id,
                'body' => $validated['body'],
            ]);

            $lockedConversation->update([
                'last_message_at' => $message->created_at,
            ]);

            return $message->load('sender:id,name,role');
        });

        return response()->json([
            'message' => $message,
        ], 201);
    }
}