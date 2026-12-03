<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;

class OrderItemController extends Controller
{
    public function index()
    {
        return response()->json(
            OrderItem::orderBy('id')->get()
        );
    }

    public function show(string $id)
    {
        return response()->json(
            OrderItem::findOrFail($id)
        );
    }
}