<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $orders = [
            [
                'id' => 1,
                'status' => OrderStatus::Delivered,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [1 => 2, 3 => 1],
            ],
            [
                'id' => 2,
                'status' => OrderStatus::Processing,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [2 => 1, 4 => 3],
            ],
            [
                'id' => 3,
                'status' => OrderStatus::Confirmed,
                'method' => PaymentMethod::COD,
                'payment_status' => PaymentStatus::Pending,
                'items' => [5 => 2, 6 => 1],
            ],
            [
                'id' => 4,
                'status' => OrderStatus::Confirmed,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [7 => 1, 8 => 2],
            ],
            [
                'id' => 5,
                'status' => OrderStatus::OutForDelivery,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [9 => 1, 10 => 4],
            ],
            [
                'id' => 6,
                'status' => OrderStatus::Pending,
                'method' => PaymentMethod::COD,
                'payment_status' => PaymentStatus::Pending,
                'items' => [1 => 1, 2 => 2],
            ],
            [
                'id' => 7,
                'status' => OrderStatus::Confirmed,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [3 => 2, 4 => 1],
            ],
            [
                'id' => 8,
                'status' => OrderStatus::Pending,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Failed,
                'items' => [5 => 1, 6 => 2],
            ],
            [
                'id' => 9,
                'status' => OrderStatus::Delivered,
                'method' => PaymentMethod::QR,
                'payment_status' => PaymentStatus::Paid,
                'items' => [7 => 2, 8 => 1],
            ],
            [
                'id' => 10,
                'status' => OrderStatus::Processing,
                'method' => PaymentMethod::COD,
                'payment_status' => PaymentStatus::Pending,
                'items' => [9 => 2, 10 => 1],
            ],
        ];

        DB::transaction(function () use ($orders) {
            $itemId = 1;

            foreach ($orders as $data) {
                $subtotal = '0.00';
                $deliveryFee = '1.00';

                $products = Product::query()
                    ->whereIn('id', array_keys($data['items']))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                // Calculate subtotal and validate stock.
                foreach ($data['items'] as $productId => $quantity) {
                    $product = $products->get($productId);

                    if (!$product) {
                        throw new RuntimeException(
                            "Product {$productId} does not exist."
                        );
                    }

                    if (!$product->is_active || $product->stock < $quantity) {
                        throw new RuntimeException(
                            "Product {$productId} is unavailable."
                        );
                    }

                    $lineTotal = bcmul(
                        $product->price,
                        (string) $quantity,
                        2
                    );

                    $subtotal = bcadd($subtotal, $lineTotal, 2);
                }

                // Create order.
                $order = new Order([
                    'id' => $data['id'],
                    'user_id' => $data['id'],
                    'address_id' => $data['id'],
                    'ordered_at' => now(),
                ]);

                $order->status = $data['status'];
                $order->subtotal = $subtotal;
                $order->delivery_fee = $deliveryFee;
                $order->total_amount = bcadd(
                    $subtotal,
                    $deliveryFee,
                    2
                );

                $order->captureDeliveryAddress();
                $order->save();

                // Create order items and deduct stock.
                foreach ($data['items'] as $productId => $quantity) {
                    $product = $products->get($productId);

                    $item = new OrderItem([
                        'id' => $itemId++,
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                    ]);

                    $item->product_name = $product->name;
                    $item->price = $product->price;
                    $item->save();

                    $product->decrement('stock', $quantity);
                }

                // Create matching payment.
                $payment = new Payment([
                    'id' => $data['id'],
                    'order_id' => $order->id,
                    'payment_method' => $data['method'],
                ]);

                $payment->payment_status = $data['payment_status'];
                $payment->total_amount = $order->total_amount;

                $payment->paid_at =
                    $data['payment_status'] === PaymentStatus::Paid
                    ? now()
                    : null;

                $payment->payment_submitted_at =
                    $data['method'] === PaymentMethod::QR
                    && $data['payment_status'] === PaymentStatus::Paid
                    ? now()
                    : null;

                $payment->refunded_at = null;
                $payment->expires_at = (
                    $payment->payment_method === PaymentMethod::QR
                    && $order->status === OrderStatus::Pending
                    && in_array(
                        $payment->payment_status,
                        [PaymentStatus::Pending, PaymentStatus::Failed],
                        true
                    )
                    && $payment->payment_submitted_at === null
                )
                    ? $order->ordered_at->copy()->addMinutes(30)
                    : null;
                $payment->save();
            }
        });
    }
}
