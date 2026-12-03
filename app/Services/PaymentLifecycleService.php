<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentLifecycleService
{
    public function submit(User $user, int $orderId): Order
    {
        return DB::transaction(function () use ($user, $orderId) {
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

            if ($payment->payment_submitted_at !== null) {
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

            $payment->payment_status = PaymentStatus::Pending;
            $payment->payment_submitted_at = now();
            $payment->save();

            return $order->load([
                'payments',
                'order_items',
            ]);
        }, 3);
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

            $payment->payment_status = PaymentStatus::Paid;
            $payment->paid_at = now();
            $payment->expires_at = null;
            $payment->save();

            $order->status = OrderStatus::Confirmed;
            $order->save();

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

            return $order->load([
                'payments',
                'order_items',
            ]);
        }, 3);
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
