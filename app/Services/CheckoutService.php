<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OverflowException;

class CheckoutService
{
    public const QR_PAYMENT_WINDOW_MINUTES = 30;
    public function __construct(
        private readonly FinancialCalculationService $calculator
    ) {}

    public function checkout(
        User $user,
        int $addressId,
        PaymentMethod $paymentMethod
    ): Order {
        abort_unless(
            $user->role === 'customer',
            403,
            'Only customers can place orders.'
        );

        return DB::transaction(function () use (
            $user,
            $addressId,
            $paymentMethod
        ) {
            // Lock the user to coordinate with address operations.
            User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Lock the customer's cart.
            $cart = Cart::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$cart) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $cartItems = $cart->cart_items()
                ->orderBy('product_id')
                ->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            // Validate and lock the delivery address.
            $address = Address::query()
                ->where('id', $addressId)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$address) {
                throw ValidationException::withMessages([
                    'address_id' => [
                        'The selected address is invalid.'
                    ],
                ]);
            }

            // Lock products in a consistent order.
            $products = Product::query()
                ->whereIn(
                    'id',
                    $cartItems->pluck('product_id')
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $calculationItems = [];

            // Validate product availability and stock.
            foreach ($cartItems as $cartItem) {
                $product = $products->get(
                    $cartItem->product_id
                );

                $quantity = (int) $cartItem->quantity;

                if (!$product || !$product->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => [
                            "Product {$cartItem->product_id} is unavailable."
                        ],
                    ]);
                }

                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        'cart' => ['Invalid product quantity.'],
                    ]);
                }

                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'cart' => [
                            "Insufficient stock for {$product->name}."
                        ],
                    ]);
                }

                $calculationItems[] = [
                    'unit_price' => $product->price,
                    'quantity' => $quantity,
                ];
            }

            // Calculate trusted financial totals.
            try {
                $totals = $this->calculator
                    ->calculateOrderTotals($calculationItems);
            } catch (OverflowException $exception) {
                throw ValidationException::withMessages([
                    'cart' => [
                        'The order exceeds the supported monetary limit.'
                    ],
                ]);
            }

            // Create the order.
            $order = new Order([
                'user_id' => $user->id,
                'address_id' => $address->id,
                'ordered_at' => now(),
            ]);

            $order->status = OrderStatus::Pending;
            $order->subtotal = $totals['subtotal'];
            $order->delivery_fee = $totals['delivery_fee'];
            $order->total_amount = $totals['total_amount'];

            $order->captureDeliveryAddress();

            $order->save();

            // Create order items and deduct stock.
            foreach ($cartItems as $cartItem) {
                $product = $products->get(
                    $cartItem->product_id
                );

                $quantity = (int) $cartItem->quantity;

                $orderItem = new OrderItem([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                ]);

                $orderItem->product_name = $product->name;
                $orderItem->price = $product->price;

                $orderItem->save();

                $product->decrement('stock', $quantity);
            }

            // Create the matching payment.
            $payment = new Payment([
                'order_id' => $order->id,
                'payment_method' => $paymentMethod,
            ]);

            $payment->payment_status = PaymentStatus::Pending;
            $payment->total_amount = $order->total_amount;
            $payment->paid_at = null;
            $payment->payment_submitted_at = null;
            $payment->refunded_at = null;
            $payment->expires_at = $paymentMethod === PaymentMethod::QR
                ? $order->ordered_at->copy()->addMinutes(
                    self::QR_PAYMENT_WINDOW_MINUTES
                )
                : null;

            $payment->save();

            // Clear items without deleting the cart.
            $cart->cart_items()->delete();

            $order->load(['order_items', 'payments']);

            $event = $paymentMethod === PaymentMethod::COD
                ? 'cod_placed'
                : 'qr_placed';

            $snapshot = clone $order;
            DB::afterCommit(static function () use ($snapshot, $event) {
                app(OrderNotificationService::class)->notify($snapshot, $event);
            });

            return $order;
        }, 3);
    }
}
