<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private function listProducts(Request $request, bool $admin)
    {
        $validated = $request->validate([
            'search'       => 'nullable|string|max:255',
            'category_id'  => 'nullable|integer|exists:categories,id',
            'brand'        => 'nullable|string|exists:brands,slug',
            'skin_type'    => 'nullable|string|exists:skin_types,slug',
            'skin_concern' => 'nullable|string|exists:skin_concerns,slug',
            'min_price'    => 'nullable|numeric|min:0',
            'max_price'    => 'nullable|numeric|min:0',
            'is_active' => $admin ? 'nullable|boolean' : 'missing',
            'stock_status' => $admin
                ? 'nullable|in:in_stock,low_stock,out_of_stock'
                : 'missing',
            'sortBy'       => [
                'nullable',
                Rule::in(['id', 'name', 'price', 'stock', 'created_at']),
            ],
            'sortDir'      => 'nullable|in:asc,desc',
            'per_page'     => 'nullable|integer|min:1|max:100',
            'perpage'      => 'nullable|integer|min:1|max:100',
            'page'         => 'nullable|integer|min:1',
        ]);

        if (
            isset($validated['min_price'], $validated['max_price'])
            && $validated['min_price'] > $validated['max_price']
        ) {
            return response()->json([
                'message' => 'Maximum price must be greater than or equal to minimum price.',
                'errors' => [
                    'max_price' => [
                        'Maximum price must be greater than or equal to minimum price.',
                    ],
                ],
            ], 422);
        }

        $query = Product::with([
            'category',
            'brand',
            'skinTypes',
            'skinConcerns',
        ]);

        if (!$admin) {
            $query->where('is_active', true);
        } elseif (isset($validated['is_active'])) {
            $query->where(
                'is_active',
                $request->boolean('is_active')
            );
        }

        if (isset($validated['search'])) {
            $query->where('name', 'ILIKE', '%' . $validated['search'] . '%');
        }

        if (isset($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        if (isset($validated['brand'])) {
            $query->whereHas('brand', function ($q) use ($validated) {
                $q->where('slug', $validated['brand']);
            });
        }

        if (isset($validated['skin_type'])) {
            $query->whereHas('skinTypes', function ($q) use ($validated) {
                $q->where('slug', $validated['skin_type']);
            });
        }

        if (isset($validated['skin_concern'])) {
            $query->whereHas('skinConcerns', function ($q) use ($validated) {
                $q->where('slug', $validated['skin_concern']);
            });
        }

        if (isset($validated['min_price'])) {
            $query->where('price', '>=', $validated['min_price']);
        }

        if (isset($validated['max_price'])) {
            $query->where('price', '<=', $validated['max_price']);
        }
        if ($admin && isset($validated['stock_status'])) {
            switch ($validated['stock_status']) {
                case 'in_stock':
                    $query->where('stock', '>', 0);
                    break;

                case 'low_stock':
                    $query->whereBetween('stock', [1, 5]);
                    break;

                case 'out_of_stock':
                    $query->where('stock', 0);
                    break;
            }
        }
        $sortBy = $validated['sortBy'] ?? 'id';
        $sortDir = $validated['sortDir'] ?? 'desc';
        $perPage = $validated['per_page'] ?? $validated['perpage'] ?? 10;

        $query->orderBy($sortBy, $sortDir);

        if ($sortBy !== 'id') {
            $query->orderBy('id', 'asc');
        }

        return response()->json(
            $query->paginate($perPage)->withQueryString()
        );
    }

    public function index(Request $request)
    {
        return $this->listProducts($request, false);
    }

    public function adminIndex(Request $request)
    {
        return $this->listProducts($request, true);
    }

    public function store(Request $request)
    {
        $validated = $request->validate(
            $this->productRules()
        );

        $this->validateProductSize($validated);

        return DB::transaction(function () use ($validated) {
            $skinTypeIds = $validated['skin_type_ids'] ?? [];
            $skinConcernIds = $validated['skin_concern_ids'] ?? [];

            unset(
                $validated['skin_type_ids'],
                $validated['skin_concern_ids']
            );

            $product = Product::create($validated);

            $product->skinTypes()->sync($skinTypeIds);
            $product->skinConcerns()->sync($skinConcernIds);

            return response()->json(
                $product->load([
                    'category',
                    'brand',
                    'skinTypes',
                    'skinConcerns',
                ]),
                201
            );
        });
    }

    public function show(string $id)
    {
        $product = Product::with([
            'category',
            'brand',
            'skinTypes',
            'skinConcerns',
        ])
            ->where('is_active', true)
            ->findOrFail($id);

        return response()->json($product);
    }

    public function adminShow(string $id)
    {
        $product = Product::with([
            'category',
            'brand',
            'skinTypes',
            'skinConcerns',
        ])->findOrFail($id);

        return response()->json($product);
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate(
            $this->productRules(true)
        );

        return DB::transaction(function () use ($validated, $id) {
            $product = Product::lockForUpdate()->findOrFail($id);

            $this->validateProductSize($validated, $product);

            $skinTypeIds = $validated['skin_type_ids'] ?? null;
            $skinConcernIds = $validated['skin_concern_ids'] ?? null;

            unset(
                $validated['skin_type_ids'],
                $validated['skin_concern_ids']
            );

            $product->update($validated);

            if ($skinTypeIds !== null) {
                $product->skinTypes()->sync($skinTypeIds);
            }

            if ($skinConcernIds !== null) {
                $product->skinConcerns()->sync($skinConcernIds);
            }

            return response()->json(
                $product->load([
                    'category',
                    'brand',
                    'skinTypes',
                    'skinConcerns',
                ])
            );
        });
    }

    public function archive(string $id)
    {
        return DB::transaction(function () use ($id) {
            $product = Product::lockForUpdate()->findOrFail($id);

            $product->is_active = false;
            $product->save();

            return response()->json([
                'message' => 'Product archived successfully.',
                'data' => $product,
            ]);
        });
    }

    public function restore(string $id)
    {
        return DB::transaction(function () use ($id) {
            $product = Product::lockForUpdate()->findOrFail($id);

            $product->is_active = true;
            $product->save();

            return response()->json([
                'message' => 'Product restored successfully.',
                'data' => $product,
            ]);
        });
    }
    private function productRules(bool $updating = false): array
    {
        $required = $updating ? 'sometimes|required' : 'required';

        return [
            'name' => "$required|string|max:255",
            'category_id' => "$required|integer|exists:categories,id",
            'brand_id' => "$required|integer|exists:brands,id",

            'price' => "$required|numeric|min:0|max:99999999.99|decimal:0,2",
            'stock' => "$required|integer|min:0|max:2147483647",

            'description' => 'sometimes|nullable|string|max:5000',
            'product_image' => 'missing',
            'ingredients' => 'sometimes|nullable|string|max:10000',
            'how_to_use' => 'sometimes|nullable|string|max:5000',

            'size_value' => 'sometimes|nullable|numeric|min:0.01|max:999999.99|decimal:0,2',
            'size_unit' => 'sometimes|nullable|in:ml,g,pcs',

            'skin_type_ids' => 'sometimes|array|max:5',
            'skin_type_ids.*' => 'required|integer|distinct|exists:skin_types,id',

            'skin_concern_ids' => 'sometimes|array|max:9',
            'skin_concern_ids.*' => 'required|integer|distinct|exists:skin_concerns,id',

            'is_active' => 'missing',
            'skin_type' => 'missing',
            'id' => 'missing',
        ];
    }
    private function validateProductSize(
        array $validated,
        ?Product $product = null
    ): void {
        $value = array_key_exists('size_value', $validated)
            ? $validated['size_value']
            : $product?->size_value;

        $unit = array_key_exists('size_unit', $validated)
            ? $validated['size_unit']
            : $product?->size_unit;

        if (($value === null) !== ($unit === null)) {
            throw ValidationException::withMessages([
                'size_value' => [
                    'Size value and size unit must be provided together.',
                ],
            ]);
        }

        if (
            $unit === 'pcs'
            && $value !== null
            && floor((float) $value) != (float) $value
        ) {
            throw ValidationException::withMessages([
                'size_value' => [
                    'Size must be a whole number when using pcs.',
                ],
            ]);
        }
    }
}
