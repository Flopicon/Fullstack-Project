<?php

namespace App\Services;

use App\Jobs\SendOrderEmail;
use App\Jobs\SendTelegramMessage;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderNotificationService
{
    public function notify(Order $order, string $event): void
    {
        try {
            $order->loadMissing(['users', 'payments']);

            $customer = $order->users;
            $payment = $order->payments;

            $details = $this->eventDetails($order, $event);

            if ($details === null) {
                return;
            }

            $details = array_merge([
                'order_id' => $order->id,
                'customer_name' => $customer->name,
                'total_amount' => $order->total_amount,
                'payment_method' => match (
                    $payment->payment_method->value
                ) {
                    'qr' => 'QR payment',
                    'cod' => 'Cash on delivery',
                    default => 'Unknown',
                },
                'order_status' => $this->formatStatus(
                    $order->status->value
                ),
                'payment_status' => $this->formatStatus(
                    $payment->payment_status->value
                ),
                'instructions' => null,
            ], $details);

            if (
                config('services.order_notifications.email')
                && filled($customer->email)
            ) {
                $this->dispatchEmail(
                    $customer->email,
                    $details
                );
            }

            if (
                config('services.order_notifications.telegram')
                && in_array($event, [
                    'cod_placed',
                    'receipt_submitted',
                ], true)
            ) {
                $this->dispatchTelegram($details);
            }
        } catch (Throwable $exception) {
            Log::warning('Unable to prepare order notification.', [
                'order_id' => $order->id,
                'event' => $event,
                'exception_type' => get_class($exception),
            ]);
        }
    }

    private function eventDetails(
        Order $order,
        string $event
    ): ?array {
        $id = $order->id;

        return match ($event) {
            'cod_placed' => [
                'subject' => "Order #{$id} received - Prettier",
                'title' => 'Thank you for your order!',
                'message' => 'We have received your cash on delivery order.',
                'instructions' => 'Please prepare the total amount when your order arrives.',
            ],

            'qr_placed' => [
                'subject' => "Payment required for order #{$id} - Prettier",
                'title' => 'Your order has been placed!',
                'message' => 'Your order is waiting for QR payment.',
                'instructions' => 'Please complete your payment and upload your receipt within 30 minutes.',
            ],

            'receipt_submitted' => [
                'subject' => "Payment submitted for order #{$id} - Prettier",
                'title' => 'Payment receipt received',
                'message' => 'Your payment receipt has been submitted successfully and is awaiting verification.',
            ],

            'payment_verified' => [
                'subject' => "Payment confirmed for order #{$id} - Prettier",
                'title' => 'Payment confirmed!',
                'message' => 'Your payment has been verified and your order is confirmed.',
            ],

            'payment_rejected' => [
                'subject' => "Payment review required for order #{$id} - Prettier",
                'title' => 'Payment could not be verified',
                'message' => 'We were unable to verify your submitted payment.',
                'instructions' => 'Please review your payment and submit a valid receipt within the new 30-minute window. Do not pay again if you have already transferred the correct amount.',
            ],

            'payment_expired' => [
                'subject' => "Order #{$id} expired - Prettier",
                'title' => 'Payment window expired',
                'message' => 'Your order has been cancelled because the payment submission window expired.',
                'instructions' => 'If you already transferred money, please contact our support team before placing another order.',
            ],

            'order_dispatched' => [
                'subject' => "Order #{$id} is on its way - Prettier",
                'title' => 'Your order is out for delivery!',
                'message' => 'Your order has been dispatched and is on its way to you.',
            ],

            'order_delivered' => [
                'subject' => "Order #{$id} delivered - Prettier",
                'title' => 'Your order has been delivered!',
                'message' => 'Thank you for choosing Prettier. We hope you enjoy your products.',
            ],

            'order_cancelled' => [
                'subject' => "Order #{$id} cancelled - Prettier",
                'title' => 'Your order has been cancelled',
                'message' => 'Your order has been cancelled successfully.',
            ],

            'payment_refunded' => [
                'subject' => "Refund recorded for order #{$id} - Prettier",
                'title' => 'Your refund has been recorded',
                'message' => 'Our team has recorded the refund for your cancelled order.',
            ],

            default => null,
        };
    }

    private function dispatchEmail(
        string $email,
        array $details
    ): void {
        try {
            SendOrderEmail::dispatch($email, $details)
                ->onQueue('default');
        } catch (Throwable $exception) {
            Log::warning('Unable to queue order email.', [
                'order_id' => $details['order_id'],
                'exception_type' => get_class($exception),
            ]);
        }
    }

    private function dispatchTelegram(array $details): void
    {
        try {
            $message = implode("\n", [
                'PRETTIER - ORDER NOTIFICATION',
                '',
                $details['title'],
                'Order: #' . $details['order_id'],
                'Total: $' . $details['total_amount'],
                'Payment: ' . $details['payment_method'],
                'Order status: ' . $details['order_status'],
                'Payment status: ' . $details['payment_status'],
                '',
                'Please check the admin dashboard.',
            ]);

            SendTelegramMessage::dispatch($message)
                ->onQueue('telegram');
        } catch (Throwable $exception) {
            Log::warning('Unable to queue Telegram notification.', [
                'order_id' => $details['order_id'],
                'exception_type' => get_class($exception),
            ]);
        }
    }

    private function formatStatus(string $status): string
    {
        return ucfirst(str_replace('_', ' ', $status));
    }
}