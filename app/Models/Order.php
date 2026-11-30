<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'id',
        'user_id',
        'address_id',
        'total_amount',
        'ordered_at',
    ];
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
