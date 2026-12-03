<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return Address::where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'recipient_name' => 'required|string|max:255',
            'phone'          => 'required|string|max:20',
            'address_line'   => 'required|string',
            'city'           => 'required|string|max:100',
            'province'       => 'required|string|max:100',
            'postal_code'    => 'required|string|max:20',
            'is_default'     => 'sometimes|boolean',
            'user_id'        => 'missing',
            'id'             => 'missing',
        ]);

        return DB::transaction(function () use ($request, $validated) {
            $user = User::lockForUpdate()
                ->findOrFail($request->user()->id);

            $addresses = $user->addresses();

            $makeDefault = ($validated['is_default'] ?? false)
                || !$addresses->where('is_default', true)->exists();

            if ($makeDefault) {
                $user->addresses()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $validated['is_default'] = $makeDefault;

            $address = $user->addresses()->create($validated);

            return response()->json($address, 201);
        });
    }

    public function show(Request $request, string $id)
    {
        return Address::where('user_id', $request->user()->id)
            ->findOrFail($id);
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_name' => 'sometimes|required|string|max:255',
            'phone'          => 'sometimes|required|string|max:20',
            'address_line'   => 'sometimes|required|string',
            'city'           => 'sometimes|required|string|max:100',
            'province'       => 'sometimes|required|string|max:100',
            'postal_code'    => 'sometimes|required|string|max:20',
            'is_default'     => 'sometimes|boolean',
            'user_id'        => 'missing',
            'id'             => 'missing',
        ]);

        return DB::transaction(function () use ($request, $id, $validated) {
            $user = User::lockForUpdate()
                ->findOrFail($request->user()->id);

            $address = $user->addresses()
                ->lockForUpdate()
                ->findOrFail($id);

            if (array_key_exists('is_default', $validated)) {
                $makeDefault = (bool) $validated['is_default'];

                if (!$makeDefault && $address->is_default) {
                    throw ValidationException::withMessages([
                        'is_default' => [
                            'Select another address as default instead.'
                        ],
                    ]);
                }

                if ($makeDefault) {
                    $user->addresses()
                        ->where('id', '!=', $address->id)
                        ->where('is_default', true)
                        ->update(['is_default' => false]);
                }
            }

            $address->update($validated);

            return response()->json($address->refresh());
        });
    }

    public function destroy(Request $request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $user = User::lockForUpdate()
                ->findOrFail($request->user()->id);

            $address = $user->addresses()
                ->lockForUpdate()
                ->findOrFail($id);

            if ($address->orders()->exists()) {
                return response()->json([
                    'message' => 'This address is referenced by existing orders and cannot be deleted.',
                ], 409);
            }

            $wasDefault = $address->is_default;

            $address->delete();

            if ($wasDefault) {
                $replacement = $user->addresses()
                    ->orderBy('id')
                    ->first();

                if ($replacement) {
                    $replacement->update([
                        'is_default' => true,
                    ]);
                }
            }

            return response()->noContent();
        });
    }
}