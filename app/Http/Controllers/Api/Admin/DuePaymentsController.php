<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtistPayment;
use App\Models\ArtistProfile;
use App\Models\Setting;
use Illuminate\Http\Request;

class DuePaymentsController extends Controller
{
    /**
     * GET /api/admin/due-payments
     *
     * Artists who still owe the platform their registration fee.
     * An artist is considered paid only when their latest payment is
     * 'paid' or 'approved'. Everyone else (no payment, pending, rejected,
     * failed) is listed here as owing the site.
     */
    public function index(Request $request)
    {
        $fee = (float) Setting::getValue('artist_registration_fee', 500);

        $query = ArtistProfile::with(['user:id,name,email,avatar_url'])
            ->orderByDesc('created_at');

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'LIKE', $search)
                  ->orWhere('stage_name', 'LIKE', $search)
                  ->orWhere('email', 'LIKE', $search);
            });
        }

        $artists = $query->get();

        // Latest payment per artist profile.
        $latestByProfile = ArtistPayment::whereIn('artist_profile_id', $artists->pluck('id'))
            ->latest('created_at')
            ->get()
            ->unique('artist_profile_id');

        $owing = $artists->map(function ($artist) use ($latestByProfile, $fee) {
            $payment = $latestByProfile->firstWhere('artist_profile_id', $artist->id);
            $status  = $payment?->status ?? 'unpaid';

            // Already settled — not owed.
            if (in_array($status, ['paid', 'approved'], true)) {
                return null;
            }

            return [
                'id'             => $artist->id,
                'name'           => $artist->stage_name ?: $artist->full_name ?: $artist->user?->name ?: '—',
                'email'          => $artist->email ?: $artist->user?->email ?: '—',
                'avatar'         => $artist->avatar_url
                                    ?: $artist->user?->avatar_url
                                    ?: "https://i.pravatar.cc/80?u={$artist->id}",
                'category'       => $artist->category ?: '—',
                'location'       => $artist->location ?: '—',
                'payment_status' => $status,
                'amount_due'     => (float) ($payment->amount ?? $fee),
                'payment_id'     => $payment?->id,
                'order_id'       => $payment?->order_id,
                'payment_date'   => $payment?->paid_at?->toDateString(),
                'joined_at'      => $artist->created_at?->toDateString(),
            ];
        })->filter()->values();

        return response()->json([
            'artists'   => $owing,
            'count'     => $owing->count(),
            'total_due' => (float) $owing->sum('amount_due'),
            'fee'       => $fee,
        ]);
    }
}