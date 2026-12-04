<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $cart = Cart::where('user_id', $request->user()->id)
            ->first();

        return response()->json([
            'data' => $cart,
        ]);
    }

    public function show(Request $request, string $id)
    {
        $cart = Cart::where('user_id', $request->user()->id)
            ->findOrFail($id);

        return response()->json([
            'message' => 'Cart retrieved successfully',
            'data' => $cart,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'missing',
            'id' => 'missing',
        ]);

        $cart = Cart::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => $cart->wasRecentlyCreated
                ? 'Cart created successfully'
                : 'Cart retrieved successfully',
            'data' => $cart,
        ], $cart->wasRecentlyCreated ? 201 : 200);
    }

    public function merge(Request $request)
    {
        abort_unless(
            $request->user()->role === 'customer',
            403,
            'Only customers can merge carts.'
        );

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*' => 'required|array:product_id,quantity',
            'items.*.product_id' =>
                'required|integer|distinct|exists:products,id',
            'items.*.quantity' =>
                'required|integer|min:1|max:2147483647',
            'user_id' => 'missing',
            'cart_id' => 'missing',
        ]);

        return DB::transaction(function () use (
            $request,
            $validated
        ) {
            $userCart = Cart::firstOrCreate([
                'user_id' => $request->user()->id,
            ]);

            $cart = Cart::lockForUpdate()
                ->findOrFail($userCart->id);

            $guestItems = collect($validated['items'])
                ->sortBy('product_id');

            $products = Product::whereIn(
                'id',
                $guestItems->pluck('product_id')
            )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($guestItems as $guestItem) {
                $product = $products->get(
                    $guestItem['product_id']
                );

                if (!$product || !$product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => [
                            'A product in your guest cart is no longer available.',
                        ],
                    ]);
                }

                $existingItem = CartItem::where(
                    'cart_id',
                    $cart->id
                )
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                $quantity =
                    (int) ($existingItem?->quantity ?? 0)
                    + (int) $guestItem['quantity'];

                if ($quantity > $product->stock) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Only {$product->stock} units of {$product->name} are available.",
                        ],
                    ]);
                }

                if ($existingItem) {
                    $existingItem->quantity = $quantity;
                    $existingItem->save();
                } else {
                    CartItem::create([
                        'cart_id' => $cart->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                    ]);
                }
            }

            $items = $cart->cart_items()
                ->with('product')
                ->orderBy('id')
                ->get()
                ->map(function (CartItem $item) {
                    $product = $item->product;

                    $status = match (true) {
                        !$product || !$product->is_active
                            => 'unavailable',
                        $product->stock <= 0
                            => 'out_of_stock',
                        $item->quantity > $product->stock
                            => 'insufficient_stock',
                        default => 'available',
                    };

                    return array_merge(
                        $item->toArray(),
                        [
                            'availability_status' => $status,
                            'available_stock' =>
                                $product?->is_active
                                    ? $product->stock
                                    : 0,
                            'can_checkout' =>
                                $status === 'available',
                        ]
                    );
                });

            return response()->json([
                'message' => 'Guest cart merged successfully.',
                'items' => $items,
            ]);
        }, 3);
    }
}