<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    private const LOW_STOCK_THRESHOLD = 5;

    public function index(): JsonResponse
    {
        $todayStart = now('Asia/Phnom_Penh')->startOfDay()->utc();
        $todayEnd = $todayStart->copy()->addDay();

        $activeProducts = Product::query()
            ->where('is_active', true);

        $paidPayments = Payment::query()
            ->where('payment_status', 'paid');

        $lowStockProducts = (clone $activeProducts)
            ->whereBetween('stock', [1, self::LOW_STOCK_THRESHOLD]);

        $statistics = [
            'active_products' => (clone $activeProducts)->count(),

            'in_stock' => (clone $activeProducts)
                ->where('stock', '>', 0)
                ->count(),

            'out_of_stock' => (clone $activeProducts)
                ->where('stock', 0)
                ->count(),

            'low_stock' => (clone $lowStockProducts)->count(),

            'total_orders' => Order::query()->count(),

            'pending_orders' => Order::query()
                ->where('status', 'pending')
                ->count(),

            'recorded_paid_amount' => (clone $paidPayments)
                ->sum('total_amount'),

            'today_sales' => (clone $paidPayments)
                ->where('paid_at', '>=', $todayStart)
                ->where('paid_at', '<', $todayEnd)
                ->sum('total_amount'),

            'awaiting_qr_verification' => Payment::query()
                ->where('payment_method', 'qr')
                ->where('payment_status', 'pending')
                ->whereNotNull('payment_submitted_at')
                ->whereHas('orders', function ($query) {
                    $query->where('status', 'pending');
                })
                ->count(),
        ];

        $recentOrders = Order::query()
            ->select([
                'id',
                'status',
                'total_amount',
                'ordered_at',
            ])
            ->with('payments:id,order_id,payment_method,payment_status')
            ->orderByDesc('ordered_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $lowStockItems = (clone $lowStockProducts)
            ->select([
                'id',
                'name',
                'stock',
                'price',
                'product_image',
            ])
            ->orderBy('stock')
            ->orderBy('id')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'statistics' => $statistics,
                'recent_orders' => $recentOrders,
                'low_stock_products' => $lowStockItems,
                'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
                'timezone' => 'Asia/Phnom_Penh',
            ],
        ]);
    }
}