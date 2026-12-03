<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function store(
        Request $request,
        CheckoutService $checkoutService
    ): JsonResponse {
        abort_unless(
            $request->user()->role === 'customer',
            403,
            'Only customers can place orders.'
        );

        $validated = $request->validate([
            'address_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'payment_method' => [
                'required',
                Rule::enum(PaymentMethod::class),
            ],
            'id' => 'missing',
            'user_id' => 'missing',
            'cart_id' => 'missing',
            'order_id' => 'missing',
            'status' => 'missing',
            'price' => 'missing',
            'subtotal' => 'missing',
            'delivery_fee' => 'missing',
            'total_amount' => 'missing',
            'payment_status' => 'missing',
            'paid_at' => 'missing',
            'ordered_at' => 'missing',
            'delivery_address' => 'missing',
            'items' => 'missing',
            'order_items' => 'missing',
        ]);

        $order = $checkoutService->checkout(
            $request->user(),
            (int) $validated['address_id'],
            PaymentMethod::from(
                $validated['payment_method']
            )
        );

        return response()->json([
            'message' => 'Order placed successfully.',
            'data' => $order,
        ], 201);
    }
}