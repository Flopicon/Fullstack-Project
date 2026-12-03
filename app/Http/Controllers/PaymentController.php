<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = Payment::query();

        if ($request->user()->role !== 'admin') {
            $query->whereHas('orders', function ($orderQuery) use ($request) {
                $orderQuery->where(
                    'user_id',
                    $request->user()->id
                );
            });
        }

        return response()->json(
            $query->orderByDesc('id')->get()
        );
    }

    public function show(Request $request, string $id)
    {
        $query = Payment::query();

        if ($request->user()->role !== 'admin') {
            $query->whereHas('orders', function ($orderQuery) use ($request) {
                $orderQuery->where(
                    'user_id',
                    $request->user()->id
                );
            });
        }

        return response()->json(
            $query->findOrFail($id)
        );
    }
}