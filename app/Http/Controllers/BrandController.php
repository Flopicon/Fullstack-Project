<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;

class BrandController extends Controller
{
    public function index()
    {
        return response()->json(
            Brand::orderBy('name')->get()
        );
    }

    public function show(string $id)
    {
        return response()->json(
            Brand::findOrFail($id)
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:brands,name',
            'slug' => 'missing',
        ]);

        $slug = $this->generateSlug($validated['name']);

        $brand = Brand::create([
            'name' => $validated['name'],
            'slug' => $slug,
        ]);

        return response()->json($brand, 201);
    }

    public function update(Request $request, string $id)
    {
        $brand = Brand::findOrFail($id);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('brands', 'name')->ignore($brand->id),
            ],
            'slug' => 'missing',
        ]);

        $brand->update([
            'name' => $validated['name'],
            'slug' => $this->generateSlug(
                $validated['name'],
                $brand->id
            ),
        ]);

        return response()->json($brand);
    }

    public function destroy(string $id)
    {
        $brand = Brand::findOrFail($id);

        if ($brand->products()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a brand assigned to products.',
            ], 409);
        }

        try {
            $brand->delete();
        } catch (QueryException $e) {
            if ($e->getCode() === '23503') {
                return response()->json([
                    'message' => 'Cannot delete a brand assigned to products.',
                ], 409);
            }

            throw $e;
        }

        return response()->noContent();
    }

    private function generateSlug(
        string $name,
        ?int $ignoreId = null
    ): string {
        $slug = Str::slug($name);

        if ($slug === '' || strlen($slug) > 100) {
            throw ValidationException::withMessages([
                'name' => ['The brand name cannot generate a valid slug.'],
            ]);
        }

        $query = Brand::where('slug', $slug);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A brand with a similar name already exists.'],
            ]);
        }

        return $slug;
    }
}