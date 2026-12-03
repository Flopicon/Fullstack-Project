<?php

namespace App\Http\Controllers;

use App\Services\PaymentLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentLifecycleController extends Controller
{
    public function submit(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless(
            $request->user()->role === 'customer',
            403,
            'Only customers can submit payments.'
        );

        $request->validate([
            'user_id' => 'missing',
            'order_id' => 'missing',
            'payment_id' => 'missing',
            'payment_status' => 'missing',
            'payment_method' => 'missing',
            'total_amount' => 'missing',
            'paid_at' => 'missing',
            'payment_submitted_at' => 'missing',
            'expires_at' => 'missing',
        ]);

        $order = $service->submit(
            $request->user(),
            $id
        );

        return response()->json([
            'message' => 'Payment submitted for verification.',
            'data' => $order,
        ]);
    }
    
    public function verify(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless(
            $request->user()->role === 'admin',
            403,
            'Only administrators can verify payments.'
        );

        $validated = $request->validate([
            'received_amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:9999999999.99',
                'regex:/^\d+(\.\d{1,2})?$/D',
            ],
            'payment_status' => 'missing',
            'payment_method' => 'missing',
            'total_amount' => 'missing',
            'paid_at' => 'missing',
            'order_id' => 'missing',
            'user_id' => 'missing',
        ]);

        $order = $service->verify(
            $id,
            (string) $validated['received_amount']
        );

        return response()->json([
            'message' => 'Payment verified successfully.',
            'data' => $order,
        ]);
    }

    public function reject(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless(
            $request->user()->role === 'admin',
            403,
            'Only administrators can reject payments.'
        );

        $request->validate([
            'payment_status' => 'missing',
            'payment_method' => 'missing',
            'total_amount' => 'missing',
            'paid_at' => 'missing',
            'expires_at' => 'missing',
            'payment_submitted_at' => 'missing',
            'order_id' => 'missing',
            'user_id' => 'missing',
        ]);

        $order = $service->reject($id);

        return response()->json([
            'message' => 'Payment rejected. A new payment window has started.',
            'data' => $order,
        ]);
    }
}
