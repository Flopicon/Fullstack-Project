<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentReceiptService
{
    public function store(
        int $orderId,
        UploadedFile $file
    ): string {
        $directory = "payment-receipts/{$orderId}";

        $filename = Str::uuid() . '.' . $file->extension();

        $key = Storage::disk('r2')->putFileAs(
            $directory,
            $file,
            $filename
        );

        if (!$key) {
            throw new RuntimeException(
                'Unable to store payment receipt.'
            );
        }

        return $key;
    }

    public function discardUnreferenced(string $key): void
    {
        if (Payment::query()->where('receipt_key', $key)->exists()) {
            return;
        }

        Storage::disk('r2')->delete($key);
    }
    
    public function download(User $user, int $orderId)
    {
        $query = Order::query()->whereKey($orderId);

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $order = $query->firstOrFail();

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->firstOrFail();

        $key = $payment->receipt_key;

        abort_unless($key, 404, 'Payment receipt not found.');

        $pattern = '~^payment-receipts/'
            . $order->id
            . '/[a-f0-9-]{36}\.(jpg|jpeg|png|webp)$~i';

        abort_unless(
            preg_match($pattern, $key),
            404
        );

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('r2');

        abort_unless(
            $disk->exists($key),
            404,
            'Payment receipt not found.'
        );

        return $disk->download(
            $key,
            "receipt-{$orderId}." . pathinfo(
                $key,
                PATHINFO_EXTENSION
            ),
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
