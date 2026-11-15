<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ArtistPayment extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'artist_profile_id',
        'order_id',
        'amount',
        'currency',
        'status',
        'payhere_payment_id',
        'payhere_status_code',
        'payhere_raw_notify',
        'paid_at',
        'approved_at',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'paid_at'     => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function artistProfile()
    {
        return $this->belongsTo(ArtistProfile::class);
    }
}