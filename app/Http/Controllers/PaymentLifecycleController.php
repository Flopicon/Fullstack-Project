<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use Illuminate\Validation\Rule;
use App\Services\PaymentLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentLifecycleController extends Controller
{
    public function updateStatus(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless($request->user()->role === 'admin', 403);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'payment_status' => 'missing',
            'total_amount' => 'missing',
            'user_id' => 'missing',
            'paid_at' => 'missing',
        ]);

        $order = $service->updateStatus(
            $id,
            OrderStatus::from($validated['status'])
        );

        return response()->json([
            'message' => 'Order status updated successfully.',
            'data' => $order,
        ]);
    }

    public function cancel(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless(
            in_array(
                $request->user()->role,
                ['admin', 'customer'],
                true
            ),
            403
        );

        $request->validate([
            'status' => 'missing',
            'payment_status' => 'missing',
            'user_id' => 'missing',
            'total_amount' => 'missing',
            'stock' => 'missing',
        ]);

        $order = $service->cancel(
            $request->user(),
            $id
        );

        return response()->json([
            'message' => 'Order cancelled successfully.',
            'data' => $order,
        ]);
    }

    public function refund(
        Request $request,
        int $id,
        PaymentLifecycleService $service
    ): JsonResponse {
        abort_unless($request->user()->role === 'admin', 403);

        $request->validate([
            'refund_confirmed' => ['required', 'accepted'],
            'payment_status' => 'missing',
            'refunded_at' => 'missing',
            'total_amount' => 'missing',
        ]);

        $order = $service->refund($id);

        return response()->json([
            'message' => 'Full refund recorded successfully.',
            'data' => $order,
        ]);
    }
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
            'receipt' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'receipt_key' => 'missing',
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
            $id,
            $request->file('receipt')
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
