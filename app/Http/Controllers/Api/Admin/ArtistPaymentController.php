<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtistPayment;
use App\Models\Notification;
use Illuminate\Http\Request;

class ArtistPaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = ArtistPayment::with([
            'user:id,name,email,avatar_url',
            'artistProfile:id,stage_name,full_name,category,avatar_url',
        ])->latest('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $payments = $query->paginate($request->integer('per_page', 15));

        return response()->json($payments);
    }

    public function show($id)
    {
        $payment = ArtistPayment::with([
            'user:id,name,email,avatar_url',
            'artistProfile:id,stage_name,full_name,category,avatar_url,location,email,phone_number',
        ])->findOrFail($id);

        return response()->json($payment);
    }

    public function approve($id)
    {
        $payment = ArtistPayment::findOrFail($id);

        if ($payment->status !== 'paid') {
            return response()->json([
                'message' => 'Only paid registration fees can be approved.',
            ], 422);
        }

        $payment->update([
            'status'      => 'approved',
            'approved_at' => now(),
        ]);

        // Make the artist visible to customers.
        if ($payment->artistProfile) {
            $payment->artistProfile->update(['is_onboarded' => true]);
        }

        if ($payment->user_id) {
            Notification::sendToUser(
                $payment->user_id,
                'artist_payment',
                'Registration Approved',
                'Your registration fee has been confirmed. Your artist profile is now live and visible to customers.',
                '/artistHome'
            );
        }

        return response()->json([
            'message' => 'Registration payment approved. Artist is now visible.',
            'payment' => $payment->fresh(),
        ]);
    }

    public function reject($id)
    {
        $payment = ArtistPayment::findOrFail($id);

        $payment->update(['status' => 'rejected']);

        if ($payment->user_id) {
            Notification::sendToUser(
                $payment->user_id,
                'artist_payment',
                'Registration Payment Rejected',
                'We could not confirm your registration fee. Please contact support at infoperforma.lk@gmail.com or +94 70 403 5236.',
                '/payment'
            );
        }

        return response()->json([
            'message' => 'Registration payment rejected.',
            'payment' => $payment->fresh(),
        ]);
    }
}