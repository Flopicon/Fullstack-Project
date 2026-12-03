<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'id',
        'order_id',
        'payment_method',
    ];

    protected $attributes = [
        'payment_status' => 'pending',
    ];

    protected $casts = [
        'payment_method' => PaymentMethod::class,
        'payment_status' => PaymentStatus::class,
        'total_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'payment_submitted_at' => 'datetime',
        'refunded_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function orders()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}