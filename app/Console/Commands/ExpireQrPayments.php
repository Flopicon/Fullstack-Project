<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\PaymentLifecycleService;
use Illuminate\Console\Command;
use Throwable;

class ExpireQrPayments extends Command
{
    protected $signature = 'payments:expire';

    protected $description = 'Cancel expired QR orders and restore stock';

    public function handle(PaymentLifecycleService $service): int
    {
        $expired = 0;
        $failed = 0;

        Payment::query()
            ->where('payment_method', PaymentMethod::QR->value)
            ->whereIn('payment_status', [
                PaymentStatus::Pending->value,
                PaymentStatus::Failed->value,
            ])
            ->whereNull('payment_submitted_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereHas('orders', function ($query) {
                $query->where(
                    'status',
                    OrderStatus::Pending->value
                );
            })
            ->chunkById(100, function ($payments) use (
                $service,
                &$expired,
                &$failed
            ) {
                foreach ($payments as $payment) {
                    try {
                        if ($service->expire($payment->order_id)) {
                            $expired++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;

                        report($exception);

                        $this->error(
                            "Failed to expire order {$payment->order_id}."
                        );
                    }
                }
            });

        $this->info("Expired orders: {$expired}");
        $this->info("Failed operations: {$failed}");

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}