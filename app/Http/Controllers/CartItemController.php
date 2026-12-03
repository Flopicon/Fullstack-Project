<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;

class CartItemController extends Controller
{
    public function index(Request $request)
    {
        $cartItems = CartItem::with('product')
            ->whereHas('cart', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            })
            ->get();

        return response()->json(
            $cartItems->map(
                fn(CartItem $item) => $this->withAvailability($item)
            )
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1|max:2147483647',
            'cart_id' => 'missing',
            'user_id' => 'missing',
            'id' => 'missing',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $userCart = Cart::firstOrCreate([
                'user_id' => $request->user()->id,
            ]);

            $cart = Cart::lockForUpdate()
                ->findOrFail($userCart->id);

            $product = Product::lockForUpdate()
                ->findOrFail($validated['product_id']);

            $cartItem = CartItem::where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $quantity = ($cartItem?->quantity ?? 0)
                + $validated['quantity'];

            $this->validateAvailability($product, $quantity);

            $created = $cartItem === null;

            if ($created) {
                $cartItem = CartItem::create([
                    'cart_id' => $cart->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                ]);
            } else {
                $cartItem->quantity = $quantity;
                $cartItem->save();
            }

            return response()->json(
                $this->withAvailability($cartItem->load('product')),
                $created ? 201 : 200
            );
        });
    }

    public function show(Request $request, string $id)
    {
        $cartItem = CartItem::with('product')
            ->whereHas('cart', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id);
            })
            ->findOrFail($id);

        return response()->json(
            $this->withAvailability($cartItem)
        );
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1|max:2147483647',
            'cart_id' => 'missing',
            'product_id' => 'missing',
            'user_id' => 'missing',
            'id' => 'missing',
        ]);

        return DB::transaction(function () use ($validated, $request, $id) {
            $cart = Cart::where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingItem = CartItem::where('cart_id', $cart->id)
                ->findOrFail($id);

            $product = Product::lockForUpdate()
                ->findOrFail($existingItem->product_id);

            $cartItem = CartItem::where('cart_id', $cart->id)
                ->lockForUpdate()
                ->findOrFail($id);

            $this->validateAvailability(
                $product,
                $validated['quantity']
            );

            $cartItem->quantity = $validated['quantity'];
            $cartItem->save();

            return response()->json(
                $this->withAvailability($cartItem->load('product'))
            );
        });
    }

    public function destroy(Request $request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $cart = Cart::where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cartItem = CartItem::where('cart_id', $cart->id)
                ->lockForUpdate()
                ->findOrFail($id);

            $cartItem->delete();

            return response()->noContent();
        });
    }

    private function validateAvailability(
        Product $product,
        int $quantity
    ): void {
        if (!$product->is_active) {
            throw ValidationException::withMessages([
                'product_id' => ['This product is no longer available.'],
            ]);
        }

        if ($product->stock <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['This product is out of stock.'],
            ]);
        }

        if ($quantity > $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => [
                    "Only {$product->stock} units are available.",
                ],
            ]);
        }
    }

    private function withAvailability(CartItem $item): array
    {
        $product = $item->product;

        $status = match (true) {
            !$product || !$product->is_active => 'unavailable',
            $product->stock <= 0 => 'out_of_stock',
            $item->quantity > $product->stock => 'insufficient_stock',
            default => 'available',
        };

        return array_merge($item->toArray(), [
            'availability_status' => $status,
            'available_stock' => $product?->is_active
                ? $product->stock
                : 0,
            'can_checkout' => $status === 'available',
        ]);
    }
}
