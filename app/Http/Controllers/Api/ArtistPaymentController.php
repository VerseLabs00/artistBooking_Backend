<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArtistPayment;
use App\Models\Notification;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ArtistPaymentController extends Controller
{
    private function payhereConfig(): array
    {
        return [
            'merchant_id'     => (string) config('services.payhere.merchant_id', ''),
            'merchant_secret' => (string) config('services.payhere.merchant_secret', ''),
            'sandbox'         => config('services.payhere.sandbox', true),
            'checkout_url'    => config('services.payhere.sandbox', true)
                                    ? 'https://sandbox.payhere.lk/pay/checkout'
                                    : 'https://www.payhere.lk/pay/checkout',
        ];
    }

    private function generateHash(string $merchantId, string $orderId, string $amount, string $currency, string $merchantSecret): string
    {
        $hashedSecret = strtoupper(md5($merchantSecret));
        return strtoupper(md5($merchantId . $orderId . $amount . $currency . $hashedSecret));
    }

    /**
     * GET /api/onboarding/payment
     * Returns the registration fee and the current payment status.
     */
    public function status(Request $request)
    {
        $user    = $request->user();
        $profile = $user->artistProfile()->first();

        $payment  = $user->artistPayments()->latest('created_at')->first();
        $amount   = (float) Setting::getValue('artist_registration_fee', 500);
        $approved = (bool) ($profile->is_onboarded ?? false);

        return response()->json([
            'amount'           => $amount,
            'currency'         => 'LKR',
            'payment_status'   => $payment->status ?? null,
            'order_id'         => $payment->order_id ?? null,
            'paid_at'          => $payment?->paid_at?->toDateTimeString(),
            'payment_approved' => $approved,
        ]);
    }

    /**
     * POST /api/onboarding/payment/initiate
     * Creates (or reuses) a pending payment and returns the PayHere payload.
     */
    public function initiate(Request $request)
    {
        $user    = $request->user();
        $profile = $user->artistProfile()->first();

        if (!$profile) {
            return response()->json(['message' => 'Complete your profile before paying.'], 422);
        }

        if ($profile->is_onboarded) {
            return response()->json(['message' => 'Your account is already active.'], 422);
        }

        $existing = $user->artistPayments()
            ->whereIn('status', ['paid', 'approved'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Registration fee already paid. Awaiting admin approval.',
                'status'  => $existing->status,
            ], 200);
        }

        $amount = (float) Setting::getValue('artist_registration_fee', 500);
        $ph     = $this->payhereConfig();

        // Reuse a still-pending payment or create a new one.
        $payment = $user->artistPayments()->where('status', 'pending')->latest('created_at')->first();

        if (!$payment) {
            $payment = $user->artistPayments()->create([
                'artist_profile_id' => $profile->id,
                'order_id'          => 'REG-' . strtoupper(Str::random(10)),
                'amount'            => $amount,
                'currency'          => 'LKR',
                'status'            => 'pending',
            ]);
        } else {
            $payment->update([
                'artist_profile_id' => $profile->id,
                'amount'            => $amount,
            ]);
        }

        $amountFormatted = number_format((float) $payment->amount, 2, '.', '');
        $currency        = 'LKR';
        $hash            = $this->generateHash($ph['merchant_id'], $payment->order_id, $amountFormatted, $currency, $ph['merchant_secret']);

        $nameParts = explode(' ', trim($user->name ?? 'Artist'), 2);

        return response()->json([
            'payment' => [
                'id'       => $payment->id,
                'order_id' => $payment->order_id,
                'amount'   => $payment->amount,
                'status'   => $payment->status,
            ],
            'payhere' => [
                'checkout_url' => $ph['checkout_url'],
                'merchant_id'  => $ph['merchant_id'],
                'order_id'     => $payment->order_id,
                'items'        => 'Artist Registration Fee',
                'amount'       => $amountFormatted,
                'currency'     => $currency,
                'hash'         => $hash,
                'first_name'   => $nameParts[0] ?: 'Artist',
                'last_name'    => $nameParts[1] ?? '',
                'email'        => $user->email,
                'phone'        => $profile->phone_number ?? '',
                'address'      => $profile->location ?? '',
                'city'         => '',
                'country'      => 'Sri Lanka',
                'notify_url'   => route('artist-payment.notify'),
                'return_url'   => env('ARTIST_PAYMENT_RETURN_URL', 'http://localhost:5173/payment/success'),
                'cancel_url'   => env('ARTIST_PAYMENT_CANCEL_URL', 'http://localhost:5173/payment/cancel'),
            ],
        ]);
    }

    /**
     * POST /api/onboarding/payment/notify
     * PayHere webhook — marks the payment as paid and alerts admins.
     */
    public function notify(Request $request)
    {
        $ph = $this->payhereConfig();

        $orderId         = $request->input('order_id');
        $statusCode      = $request->input('status_code');
        $payhereAmount   = $request->input('payhere_amount');
        $payhereCurrency = $request->input('payhere_currency');
        $md5sig          = $request->input('md5sig');
        $paymentId       = $request->input('payment_id');

        $payment = ArtistPayment::where('order_id', $orderId)->first();
        if (!$payment) {
            return response()->json(['message' => 'Payment not found'], 404);
        }

        $localMd5sig = strtoupper(md5(
            $ph['merchant_id'] . $orderId . $payhereAmount . $payhereCurrency .
            $statusCode . strtoupper(md5($ph['merchant_secret']))
        ));

        if (!hash_equals($localMd5sig, (string) $md5sig)) {
            \Log::warning('PayHere artist payment signature mismatch', ['order_id' => $orderId]);
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $payment->update([
            'payhere_payment_id'  => $paymentId,
            'payhere_status_code' => $statusCode,
            'payhere_raw_notify'  => json_encode($request->all()),
        ]);

        if ($statusCode == 2) {
            $payment->update(['status' => 'paid', 'paid_at' => now()]);

            $artistName = $payment->artistProfile
                ? ($payment->artistProfile->stage_name ?: $payment->artistProfile->full_name)
                : ($payment->user?->name ?? 'An artist');

            Notification::sendToAdmins(
                'artist_payment',
                'Artist Registration Fee Paid',
                "{$artistName} paid the registration fee (order {$payment->order_id}). Review and approve to make the account visible.",
                '/artist-payments'
            );
        } elseif (in_array($statusCode, [-1, -2, -3])) {
            $payment->update(['status' => 'failed']);
        }

        return response()->json(['message' => 'Notification received']);
    }
}