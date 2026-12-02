<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'id',
        'category_id',
        'brand_id',
        'name',
        'description',
        'price',
        'stock',
        'product_image',
        'size_value',
        'size_unit',
        'ingredients',
        'how_to_use',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock' => 'integer',
        'size_value' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function skinTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            SkinType::class,
            'product_skin_type'
        );
    }

    public function skinConcerns(): BelongsToMany
    {
        return $this->belongsToMany(
            SkinConcern::class,
            'product_skin_concern'
        );
    }

    public function orderItem(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function cartItem(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }
}