<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use Illuminate\Http\Request;

class ArtistController extends Controller
{

    public function index(Request $request)
    {
        $query = ArtistProfile::with(['user:id,name,email', 'user.artistMedia']);

        if ($request->filled('status')) {
            $query->where('verification_status', $request->status);
        }

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function($q) use ($search) {
                $q->where('full_name', 'LIKE', $search)
                  ->orWhere('stage_name', 'LIKE', $search)
                  ->orWhere('email', 'LIKE', $search);
            });
        }

        $artists = $query->paginate($request->integer('per_page', 15));

        // Registration fee status per artist, so the admin can verify documents
        // and payment together before making a profile visible.
        $paymentByProfile = \App\Models\ArtistPayment::whereIn('artist_profile_id', $artists->pluck('id'))
            ->latest('created_at')
            ->get()
            ->unique('artist_profile_id');

        $artists->getCollection()->transform(function ($artist) use ($paymentByProfile) {
            $payment = $paymentByProfile->firstWhere('artist_profile_id', $artist->id);

            $artist->setAttribute('payment_status', $payment?->status ?? 'unpaid');
            $artist->setAttribute('payment_id', $payment?->id);
            $artist->setAttribute('payment_amount', $payment ? (float) $payment->amount : null);
            $artist->setAttribute('payment_paid_at', $payment?->paid_at);

            return $artist;
        });

        return response()->json($artists);
    }


    public function show($id)
    {
        $artist = ArtistProfile::with(['user', 'bankDetails', 'user.artistMedia'])->findOrFail($id);
        
        if ($artist->bankDetails) {
            $artist->bankDetails->makeVisible('account_number');
        }

        // Registration fee details for the bank/payment verification check.
        $payment = \App\Models\ArtistPayment::where('artist_profile_id', $artist->id)
            ->latest('created_at')
            ->first();

        $artist->setAttribute('payment_status', $payment?->status ?? 'unpaid');
        $artist->setAttribute('payment', $payment);

        return response()->json($artist);
    }


    public function verify(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:approved,rejected',
        ]);

        $status = $request->status === 'approved' ? 'verified' : 'rejected';

        $artist = ArtistProfile::findOrFail($id);
        // Verification of documents does NOT make the artist visible. Visibility is
        // granted separately when an admin approves the artist registration fee.
        $artist->update([
            'verification_status' => $status,
        ]);

        // Send notification to the artist
        if ($artist->user_id) {
            $title = ($status === 'verified') ? 'Documents Verified' : 'Account Suspended';
            $message = ($status === 'verified')
                ? "Your verification documents have been approved. Your profile will become visible to customers once your registration fee payment is confirmed."
                : "Your artist profile has been suspended by the platform administration. To discuss reactivation, please contact us at infoperforma.lk@gmail.com or +94 70 403 5236.";
            
            \App\Models\Notification::sendToUser(
                $artist->user_id,
                'status_change',
                $title,
                $message,
                '/account'
            );
        }

        return response()->json([
            'message' => "Artist profile has been " . ($status === 'verified' ? 'approved' : 'rejected'),
            'artist' => $artist
        ]);
    }


    /**
     * Approve an artist's registration fee payment by artist id.
     * This is the payment half of verification; documents are approved separately
     * via verify(). Approving makes the profile visible to customers.
     */
    public function approvePayment($id)
    {
        $artist = ArtistProfile::findOrFail($id);

        $payment = \App\Models\ArtistPayment::where('artist_profile_id', $artist->id)
            ->latest('created_at')
            ->first();

        if ($payment && $payment->status === 'approved') {
            return response()->json([
                'message' => 'Registration fee is already approved.',
                'artist'  => $artist,
            ], 409);
        }

        if ($payment && $payment->status !== 'paid') {
            return response()->json([
                'message' => 'Only paid registration fees can be approved.',
            ], 422);
        }

        if ($payment) {
            $payment->update([
                'status'      => 'approved',
                'approved_at' => now(),
            ]);
        } else {
            // The artist paid outside the app (bank transfer, cash, etc.) and no
            // PayHere record exists. Record the approval so the audit trail exists.
            \App\Models\ArtistPayment::create([
                'user_id'           => $artist->user_id,
                'artist_profile_id' => $artist->id,
                'order_id'          => 'MANUAL-' . strtoupper(\Illuminate\Support\Str::random(10)),
                'amount'            => (float) \App\Models\Setting::getValue('artist_registration_fee', 500),
                'currency'          => 'LKR',
                'status'            => 'approved',
                'paid_at'           => now(),
                'approved_at'       => now(),
            ]);
        }

        // Make the artist visible to customers.
        $artist->update(['is_onboarded' => true]);

        if ($artist->user_id) {
            \App\Models\Notification::sendToUser(
                $artist->user_id,
                'artist_payment',
                'Registration Approved',
                'Your registration fee has been confirmed. Your artist profile is now live and visible to customers.',
                '/artistHome'
            );
        }

        return response()->json([
            'message' => 'Registration payment approved. Artist is now visible.',
            'artist'  => $artist->fresh(),
        ]);
    }


    public function toggleOnboard($id)
    {
        $artist = ArtistProfile::findOrFail($id);
        $artist->update(['is_onboarded' => !$artist->is_onboarded]);


        $artistName = $artist->stage_name ?: $artist->full_name;
        \App\Models\Notification::sendToAdmins(
            'artist',
            $artist->is_onboarded ? 'Artist Re-activated' : 'Artist Suspended',
            "{$artistName} account was " . ($artist->is_onboarded ? 're-activated' : 'suspended') . " due to disputes.",
            "/artists/{$id}"
        );


        if ($artist->user_id) {
            NotificationController::send(
                $artist->user_id,
                $artist->is_onboarded ? 'Account Re-activated' : 'Account Suspended',
                "Your artist profile has been " . ($artist->is_onboarded ? 're-activated' : 'suspended') . " by the platform administration. To discuss reactivation, please contact us at infoperforma.lk@gmail.com or +94 70 403 5236.",
                '/profile'
            );
        }

        return response()->json([
            'message' => "Artist visibility toggled.",
            'is_onboarded' => $artist->is_onboarded
        ]);
    }


    public function destroy($id)
    {
        $artist = ArtistProfile::findOrFail($id);
        
        // Delete the associated user which will cascade delete the profile and media
        if ($artist->user) {
            $artist->user->delete();
        } else {
            $artist->delete();
        }

        return response()->json(['message' => 'Artist profile and associated user account deleted successfully.']);
    }
}
