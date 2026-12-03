<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductImageController extends Controller
{
    public function store(Request $request, string $id)
    {
        $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        Product::findOrFail($id);

        $file = $request->file('image');
        $filename = Str::uuid() . '.' . $file->extension();
        $key = 'products/' . $filename;

        $disk = Storage::disk('r2');

        try {
            $stored = $disk->putFileAs(
                'products',
                $file,
                $filename
            );

            if (!$stored) {
                throw new \RuntimeException(
                    'Image upload failed.'
                );
            }

            $product = DB::transaction(function () use ($id, $key) {
                $product = Product::lockForUpdate()->findOrFail($id);

                $product->product_image = $key;
                $product->save();

                return $product;
            });
        } catch (Throwable $exception) {
            try {
                $disk->delete($key);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            report($exception);

            return response()->json([
                'message' => 'Unable to upload product image.',
            ], 500);
        }

        return response()->json([
            'message' => 'Product image uploaded successfully.',
            'data' => [
                'product_id' => $product->id,
                'product_image' => $product->product_image,
                'image_url' => url(
                    '/api/product-images/' . $filename
                ),
            ],
        ], 201);
    }

    public function show(string $filename)
    {
        abort_unless(
            preg_match(
                '/^[a-f0-9-]{36}\.(jpg|jpeg|png|webp)$/i',
                $filename
            ),
            404
        );

        $key = 'products/' . $filename;

        $disk = Storage::disk('r2');

        abort_unless($disk->exists($key), 404);

        $extension = strtolower(
            pathinfo($filename, PATHINFO_EXTENSION)
        );

        $contentType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };

        $stream = $disk->readStream($key);

        abort_unless(is_resource($stream), 404);

        return response()->stream(
            function () use ($stream) {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            200,
            [
                'Content-Type' => $contentType,
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
                'Cache-Control' => 'public, max-age=86400',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}