<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsBusRental extends Model
{
    protected $fillable = [
        'user_id',
        'transaction_id',
        'client_request_id',
        'provider_order_id',
        'area_code',
        'area_name',
        'dialing_code',
        'mobile_number',
        'purpose',
        'months',
        'unit_price',
        'amount',
        'status',
        'remark',
        'expires_at',
        'keep_at',
    ];

    protected $casts = [
        'unit_price' => 'decimal:4',
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'keep_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}