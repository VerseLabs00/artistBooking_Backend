<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    /**
     * Resolve a booking the given user is allowed to chat about.
     * Chat unlocks once the artist has accepted the booking (confirmed/completed).
     *
     * @return array{0: Booking, 1: User, 2: User}
     */
    private function resolveConversation(User $user, string $bookingId): array
    {
        $booking = Booking::with(['artistProfile.user', 'customer'])->findOrFail($bookingId);

        // Compare user ids (never profile ids) so an artist cannot open another
        // artist's conversation by guessing a profile id.
        $artistUserId = $booking->artistProfile?->user_id;
        $isCustomer   = $booking->customer_id === $user->id;
        $isArtist     = $artistUserId !== null && (string) $artistUserId === (string) $user->id;

        if (!$isCustomer && !$isArtist) {
            abort(403, 'You are not part of this conversation.');
        }

        if (!in_array($booking->booking_status, ['confirmed', 'completed'])) {
            abort(403, 'Chat is available only after the artist accepts the booking.');
        }

        if ($isArtist) {
            $me   = $booking->artistProfile->user;
            $other = $booking->customer;
        } else {
            $me   = $booking->customer;
            $other = $booking->artistProfile?->user;
        }

        return [$booking, $me, $other];
    }

    /**
     * GET /api/chat/conversations
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'artist') {
            $bookings = Booking::with(['artistProfile.user', 'customer'])
                ->whereHas('artistProfile', fn ($q) => $q->where('user_id', $user->id))
                ->whereIn('booking_status', ['confirmed', 'completed'])
                ->latest('updated_at')
                ->get();
        } else {
            $bookings = Booking::with(['artistProfile.user', 'customer'])
                ->where('customer_id', $user->id)
                ->whereIn('booking_status', ['confirmed', 'completed'])
                ->latest('updated_at')
                ->get();
        }

        $conversations = $bookings->map(function (Booking $booking) use ($user) {
            $isArtist = $booking->artistProfile?->user_id === $user->id;
            $other    = $isArtist ? $booking->customer : $booking->artistProfile?->user;

            $lastMessage = $booking->messages()->latest('created_at')->first();
            $unread      = $booking->messages()
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();

            $avatarUrl = null;
            if ($other) {
                if ($other->role === 'artist' && $booking->artistProfile) {
                    $avatarUrl = $booking->artistProfile->avatar_url;
                } else {
                    $avatarUrl = $other->avatar_url;
                }
            }

            return [
                'booking_id'      => $booking->id,
                'booking_status'  => $booking->booking_status,
                'event_date'      => $booking->event_date?->toDateString(),
                'event_type'      => $booking->event_type,
                'other_user'      => $other ? [
                    'id'         => $other->id,
                    'name'       => $other->name,
                    'avatar_url' => $avatarUrl,
                    'role'       => $other->role,
                ] : null,
                'last_message'    => $lastMessage?->body,
                'last_message_at' => $lastMessage?->created_at?->toDateTimeString(),
                'unread_count'    => (int) $unread,
            ];
        })->values();

        return response()->json(['data' => $conversations]);
    }

    /**
     * GET /api/chat/{bookingId}/messages
     */
    public function messages(string $bookingId, Request $request)
    {
        [$booking, $me] = $this->resolveConversation($request->user(), $bookingId);

        $messages = $booking->messages()
            ->with('sender:id,name,avatar_url,role')
            ->orderBy('created_at')
            ->get()
            ->map(fn (Message $m) => [
                'id'          => $m->id,
                'sender_id'   => $m->sender_id,
                'sender_name' => $m->sender?->name,
                'body'        => $m->body,
                // The server knows who is authenticated, so it says which bubbles
                // are the caller's own. The client must not guess this from
                // localStorage (both apps share one origin and both keys exist).
                'mine'        => (string) $m->sender_id === (string) $me->id,
                'created_at'  => $m->created_at?->toDateTimeString(),
                'time'        => $m->created_at?->diffForHumans(),
            ]);

        return response()->json(['data' => $messages]);
    }

    /**
     * POST /api/chat/{bookingId}/messages
     */
    public function sendMessage(string $bookingId, Request $request)
    {
        [$booking, $me] = $this->resolveConversation($request->user(), $bookingId);

        $validated = $request->validate([
            'body' => 'required|string|max:2000',
        ]);

        $message = $booking->messages()->create([
            'sender_id' => $me->id,
            'body'      => $validated['body'],
        ]);

        // Let the other participant know about the reply.
        $meIsCustomer = $me->id === $booking->customer_id;
        $otherId      = $meIsCustomer ? $booking->artistProfile?->user_id : $booking->customer_id;

        if ($otherId) {
            \App\Models\Notification::sendToUser(
                $otherId,
                'chat',
                'New Message',
                "You have a new message about booking #{$booking->payhere_order_id}.",
                $meIsCustomer ? '/bookingRequests' : '/customerAccount'
            );
        }

        return response()->json([
            'message' => [
                'id'          => $message->id,
                'sender_id'   => $message->sender_id,
                'sender_name' => $me->name,
                'body'        => $message->body,
                'mine'        => true,
                'created_at'  => $message->created_at?->toDateTimeString(),
                'time'        => $message->created_at?->diffForHumans(),
            ],
        ], 201);
    }

    /**
     * PUT /api/chat/{bookingId}/read
     */
    public function markRead(string $bookingId, Request $request)
    {
        [$booking] = $this->resolveConversation($request->user(), $bookingId);

        $booking->messages()
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Marked as read.']);
    }
}