<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use App\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Enum;

class OrderController extends Controller
{
    // Get all orders
    public function index(Request $request)
    {
        $search = $request->input('search');
        $userId = $request->input('user_id'); // Capture user_id filter

        // ==== dynamic ====
        $sortBy = $request->input('sortBy');
        $sortDir = $request->input('sortDir');

        // ==== static =====
        // $sortBy = $request->query('sortBy', 'id');
        // $sortDir = $request->query('sortDir', 'desc');

        // Get limit for pagination (default to 10 if not provided)
        $limit = $request->query('limit', 10);

        // Combine filters, relationship loading, sorting, and pagination
        $orders = Order::with(['users', 'order_items'])
            ->when($search, function ($query, $search) {
                return $query->where('status', 'LIKE', "%{$search}%");
            })
            ->when($userId, function ($query, $userId) {
                return $query->where('user_id', $userId);
            })
            ->orderBy($sortBy ?? 'id', $sortDir ?? 'desc')
            ->paginate($limit);

        return response()->json($orders);
    }

    // Get one order
    public function show(string $id)
    {
        try {
            $order = Order::with([
                'users',
                'addresses',
                'payments',
                'order_items'
            ])->find($id);

            if (!$order) {
                return response()->json([
                    'message' => 'Order not found'
                ], 404);
            }

            return response()->json([
                'message' => 'Order retrieved successfully',
                'data' => $order
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    // Create order
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'address_id' => 'required|integer|exists:addresses,id',
            'total_amount' => 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($validated) {
            $order = new Order($validated);

            $order->ordered_at = now();
            $order->captureDeliveryAddress();
            $order->save();

            return response()->json([
                'message' => 'Order created successfully',
                'data' => $order
            ], 201);
        });
    }

    // Update order
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'status' => ['required', new Enum(OrderStatus::class)],
        ]);

        return DB::transaction(function () use ($validated, $id) {
            $order = Order::lockForUpdate()->find($id);

            if (!$order) {
                return response()->json([
                    'message' => 'Order not found'
                ], 404);
            }

            $newStatus = OrderStatus::from($validated['status']);

            if ($order->status === $newStatus) {
                return response()->json([
                    'message' => 'Order status is unchanged',
                    'data' => $order
                ], 200);
            }

            if (!$order->status->canTransitionTo($newStatus)) {
                return response()->json([
                    'message' => 'Invalid order status transition',
                    'current_status' => $order->status->value,
                    'requested_status' => $newStatus->value,
                    'allowed_transitions' => array_map(
                        fn(OrderStatus $status) => $status->value,
                        $order->status->allowedTransitions()
                    ),
                ], 409);
            }

            $order->status = $newStatus;
            $order->save();

            return response()->json([
                'message' => 'Order status updated successfully',
                'data' => $order
            ], 200);
        });
    }

    // Delete order
    public function destroy(string $id)
    {
        try {
            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'message' => 'Order not found'
                ], 404);
            }

            $order->delete();

            return response()->json([
                'message' => 'Order deleted successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
