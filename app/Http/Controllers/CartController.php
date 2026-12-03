<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Cart;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $cart = Cart::where('user_id', $request->user()->id)
            ->first();

        return response()->json([
            'data' => $cart,
        ]);
    }

    public function show(Request $request, string $id)
    {
        $cart = Cart::where('user_id', $request->user()->id)
            ->findOrFail($id);

        return response()->json([
            'message' => 'Cart retrieved successfully',
            'data' => $cart,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'missing',
            'id' => 'missing',
        ]);

        $cart = Cart::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => $cart->wasRecentlyCreated
                ? 'Cart created successfully'
                : 'Cart retrieved successfully',
            'data' => $cart,
        ], $cart->wasRecentlyCreated ? 201 : 200);
    }
}
