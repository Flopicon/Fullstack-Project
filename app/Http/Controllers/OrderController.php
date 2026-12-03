<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => 'sometimes|nullable|string|max:100',
            'user_id' => 'sometimes|integer|min:1',
            'sortBy' => [
                'sometimes',
                Rule::in([
                    'id',
                    'ordered_at',
                    'total_amount',
                    'status',
                    'created_at',
                    'updated_at',
                ]),
            ],
            'sortDir' => [
                'sometimes',
                Rule::in(['asc', 'desc']),
            ],
            'limit' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();

        $query = Order::with([
            'users',
            'order_items',
            'payments',
        ]);

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        } elseif (isset($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (!empty($validated['search'])) {
            $query->where(
                'status',
                'LIKE',
                '%' . $validated['search'] . '%'
            );
        }

        $orders = $query
            ->orderBy(
                $validated['sortBy'] ?? 'id',
                $validated['sortDir'] ?? 'desc'
            )
            ->paginate($validated['limit'] ?? 10);

        return response()->json($orders);
    }

    public function show(Request $request, string $id)
    {
        $query = Order::with([
            'users',
            'payments',
            'order_items',
        ]);

        if ($request->user()->role !== 'admin') {
            $query->where(
                'user_id',
                $request->user()->id
            );
        }

        $order = $query->findOrFail($id);

        return response()->json([
            'message' => 'Order retrieved successfully',
            'data' => $order,
        ]);
    }
}