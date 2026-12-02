<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Order extends Model
{
    protected $fillable = [
        'id',
        'user_id',
        'address_id',
        'ordered_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];


    protected $casts = [
        'status' => OrderStatus::class,
        'delivery_address' => 'array',
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'ordered_at' => 'datetime',
    ];

    public function captureDeliveryAddress(): void
    {
        $address = Address::query()
            ->where('id', $this->address_id)
            ->where('user_id', $this->user_id)
            ->first();

        if (!$address) {
            throw ValidationException::withMessages([
                'address_id' => [
                    'The selected address does not belong to this user.'
                ],
            ]);
        }

        $this->delivery_address = $address->only([
            'recipient_name',
            'phone',
            'address_line',
            'city',
            'province',
            'postal_code',
        ]);
    }

    public function payments()
    {
        return $this->hasOne(Payment::class);
    }

    public function users()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function addresses()
    {
        return $this->belongsTo(Address::class, 'address_id');
    }

    public function order_items()
    {
        return $this->hasMany(OrderItem::class);
    }
}
