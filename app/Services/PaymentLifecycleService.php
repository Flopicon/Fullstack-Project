<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;
use App\Models\Product;
use Illuminate\Validation\ValidationException;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentLifecycleService
{
    public function expire(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            [$order, $payment] = $this->lockOrderAndPayment($orderId);

            if (
                $order->status !== OrderStatus::Pending
                || $payment->payment_method !== PaymentMethod::QR
                || !in_array($payment->payment_status, [
                    PaymentStatus::Pending,
                    PaymentStatus::Failed,
                ], true)
                || $payment->payment_submitted_at !== null
                || $payment->expires_at === null
                || $payment->expires_at->gt(now())
            ) {
                return false;
            }

            $this->cancelLockedOrder($order, $payment);

            $this->notifyAfterCommit($order, 'payment_expired');

            return true;
        }, 3);
    }
    public function updateStatus(
        int $orderId,
        OrderStatus $newStatus
    ): Order {
        return DB::transaction(function () use ($orderId, $newStatus) {
            [$order, $payment] = $this->lockOrderAndPayment($orderId);

            abort_if(
                $newStatus === OrderStatus::Cancelled,
                409,
                'Use the cancellation endpoint.'
            );

            if ($order->status === $newStatus) {
                return $order->load(['payments', 'order_items']);
            }

            abort_unless(
                $order->status->canTransitionTo($newStatus),
                409,
                'Invalid order status transition.'
            );

            if ($payment->payment_method === PaymentMethod::QR) {
                abort_unless(
                    $payment->payment_status === PaymentStatus::Paid,
                    409,
                    'QR payment must be verified first.'
                );
            }

            if ($payment->payment_method === PaymentMethod::COD) {
                if ($newStatus === OrderStatus::OutForDelivery) {
                    abort_unless(
                        $payment->payment_status === PaymentStatus::Pending,
                        409,
                        'Invalid COD payment status.'
                    );

                    $payment->payment_status = PaymentStatus::Paid;
                    $payment->paid_at = now();
                    $payment->save();
                } elseif ($newStatus === OrderStatus::Delivered) {
                    abort_unless(
                        $payment->payment_status === PaymentStatus::Paid,
                        409,
                        'COD payment has not been settled.'
                    );
                } else {
                    abort_unless(
                        $payment->payment_status === PaymentStatus::Pending,
                        409,
                        'Invalid COD payment status.'
                    );
                }
            }

            $order->status = $newStatus;
            $order->save();

            $event = match ($newStatus) {
                OrderStatus::OutForDelivery => 'order_dispatched',
                OrderStatus::Delivered => 'order_delivered',
                default => null,
            };

            if ($event !== null) {
                $this->notifyAfterCommit($order, $event);
            }

            return $order->load(['payments', 'order_items']);
        }, 3);
    }

    public function cancel(
        User $user,
        int $orderId
    ): Order {
        return DB::transaction(function () use ($user, $orderId) {
            $query = Order::query()->whereKey($orderId);

            if ($user->role !== 'admin') {
                $query->where('user_id', $user->id);
            }

            $order = $query->lockForUpdate()->firstOrFail();

            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === OrderStatus::Cancelled) {
                return $order->load(['payments', 'order_items']);
            }

            if ($user->role !== 'admin') {
                abort_unless(
                    $order->status === OrderStatus::Pending,
                    409,
                    'Customers can only cancel pending orders.'
                );
            }

            $this->cancelLockedOrder($order, $payment);

            $this->notifyAfterCommit($order, 'order_cancelled');

            return $order->load(['payments', 'order_items']);
        }, 3);
    }

    private function cancelLockedOrder(
        Order $order,
        Payment $payment
    ): void {
        abort_unless(
            $order->status->canTransitionTo(OrderStatus::Cancelled),
            409,
            'This order cannot be cancelled.'
        );

        abort_if(
            $payment->payment_method === PaymentMethod::QR
                && $payment->payment_status === PaymentStatus::Pending
                && $payment->payment_submitted_at !== null,
            409,
            'Review the submitted payment before cancelling.'
        );

        abort_unless(
            in_array($payment->payment_status, [
                PaymentStatus::Pending,
                PaymentStatus::Failed,
                PaymentStatus::Paid,
            ], true),
            409,
            'Invalid payment status for cancellation.'
        );

        $items = $order->order_items()
            ->orderBy('product_id')
            ->get();

        $products = Product::query()
            ->whereIn('id', $items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($items as $item) {
            $product = $products->get($item->product_id);

            abort_unless(
                $product !== null,
                409,
                'Cannot restore stock for a missing product.'
            );

            $product->increment('stock', $item->quantity);
        }

        if ($payment->payment_status !== PaymentStatus::Paid) {
            $payment->payment_status = PaymentStatus::Cancelled;
            $payment->payment_submitted_at = null;
        }

        $payment->expires_at = null;
        $payment->save();

        $order->status = OrderStatus::Cancelled;
        $order->save();
    }

    public function refund(int $orderId): Order
    {
        return DB::transaction(function () use ($orderId) {
            [$order, $payment] = $this->lockOrderAndPayment($orderId);

            abort_unless(
                $order->status === OrderStatus::Cancelled,
                409,
                'Only cancelled orders can be refunded.'
            );

            if ($payment->payment_status === PaymentStatus::Refunded) {
                return $order->load(['payments', 'order_items']);
            }

            abort_unless(
                $payment->payment_status === PaymentStatus::Paid,
                409,
                'Only paid payments can be refunded.'
            );

            $payment->payment_status = PaymentStatus::Refunded;
            $payment->refunded_at = now();
            $payment->expires_at = null;
            $payment->save();

            $this->notifyAfterCommit($order, 'payment_refunded');

            return $order->load(['payments', 'order_items']);
        }, 3);
    }
    public function submit(
        User $user,
        int $orderId,
        UploadedFile $receipt
    ): Order {
        $receiptService = app(PaymentReceiptService::class);
        $uploadedKey = null;

        try {
            return DB::transaction(function () use (
                $user,
                $orderId,
                $receipt,
                $receiptService,
                &$uploadedKey
            ) {
                $order = Order::query()
                    ->whereKey($orderId)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $payment = Payment::query()
                    ->where('order_id', $order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $order->status === OrderStatus::Pending,
                    409,
                    'Only pending orders can submit payments.'
                );

                abort_unless(
                    $payment->payment_method === PaymentMethod::QR,
                    409,
                    'Only QR payments require submission.'
                );

                abort_unless(
                    in_array(
                        $payment->payment_status,
                        [
                            PaymentStatus::Pending,
                            PaymentStatus::Failed,
                        ],
                        true
                    ),
                    409,
                    'This payment cannot be submitted.'
                );

                if (
                    $payment->payment_submitted_at !== null
                    && $payment->receipt_key !== null
                ) {
                    return $order->load([
                        'payments',
                        'order_items',
                    ]);
                }

                abort_if(
                    $payment->expires_at === null
                        || $payment->expires_at->lte(now()),
                    409,
                    'The payment window has expired.'
                );

                $uploadedKey = $receiptService->store(
                    $order->id,
                    $receipt
                );

                abort_if(
                    $payment->expires_at->lte(now()),
                    409,
                    'The payment window has expired.'
                );

                $payment->receipt_key = $uploadedKey;
                $payment->payment_status = PaymentStatus::Pending;
                $payment->payment_submitted_at = now();
                $payment->save();

                $this->notifyAfterCommit($order, 'receipt_submitted');

                return $order->load([
                    'payments',
                    'order_items',
                ]);
            }, 1);
        } catch (Throwable $exception) {
            if ($uploadedKey !== null) {
                try {
                    $receiptService->discardUnreferenced(
                        $uploadedKey
                    );
                } catch (Throwable $cleanupException) {
                    Log::warning(
                        'Failed to clean up payment receipt.',
                        [
                            'order_id' => $orderId,
                            'exception_type' => get_class($cleanupException),
                        ]
                    );
                }
            }

            throw $exception;
        }
    }

    public function verify(
        int $orderId,
        string $receivedAmount
    ): Order {
        return DB::transaction(function () use (
            $orderId,
            $receivedAmount
        ) {
            [$order, $payment] = $this->lockOrderAndPayment(
                $orderId
            );

            abort_unless(
                $payment->payment_method === PaymentMethod::QR,
                409,
                'Only QR payments require manual verification.'
            );

            if (
                bccomp(
                    $receivedAmount,
                    $payment->total_amount,
                    2
                ) !== 0
            ) {
                throw ValidationException::withMessages([
                    'received_amount' => [
                        'The received amount must match the payment total.',
                    ],
                ]);
            }

            if ($payment->payment_status === PaymentStatus::Paid) {
                return $order->load([
                    'payments',
                    'order_items',
                ]);
            }

            $this->ensureAwaitingVerification(
                $order,
                $payment
            );

            abort_unless(
                $payment->receipt_key !== null,
                409,
                'A payment receipt is required before verification.'
            );

            $payment->payment_status = PaymentStatus::Paid;
            $payment->paid_at = now();
            $payment->expires_at = null;
            $payment->save();

            $order->status = OrderStatus::Confirmed;
            $order->save();

            $this->notifyAfterCommit($order, 'payment_verified');

            return $order->load([
                'payments',
                'order_items',
            ]);
        }, 3);
    }

    public function reject(int $orderId): Order
    {
        return DB::transaction(function () use ($orderId) {
            [$order, $payment] = $this->lockOrderAndPayment(
                $orderId
            );

            $this->ensureAwaitingVerification(
                $order,
                $payment
            );

            $payment->payment_status = PaymentStatus::Failed;
            $payment->payment_submitted_at = null;
            $payment->expires_at = now()->addMinutes(
                CheckoutService::QR_PAYMENT_WINDOW_MINUTES
            );

            $payment->save();

            $this->notifyAfterCommit($order, 'payment_rejected');

            return $order->load([
                'payments',
                'order_items',
            ]);
        }, 3);
    }

    private function notifyAfterCommit(Order $order, string $event): void
    {
        $snapshot = clone $order;
        $snapshot->load(['users', 'payments']);

        DB::afterCommit(static function () use ($snapshot, $event) {
            app(OrderNotificationService::class)->notify($snapshot, $event);
        });
    }

    private function lockOrderAndPayment(int $orderId): array
    {
        $order = Order::query()
            ->whereKey($orderId)
            ->lockForUpdate()
            ->firstOrFail();

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->firstOrFail();

        return [$order, $payment];
    }

    private function ensureAwaitingVerification(
        Order $order,
        Payment $payment
    ): void {
        abort_unless(
            $order->status === OrderStatus::Pending,
            409,
            'Only pending orders can be reviewed.'
        );

        abort_unless(
            $payment->payment_method === PaymentMethod::QR,
            409,
            'Only QR payments require verification.'
        );

        abort_unless(
            $payment->payment_status === PaymentStatus::Pending
                && $payment->payment_submitted_at !== null,
            409,
            'This payment is not awaiting verification.'
        );
    }
}
