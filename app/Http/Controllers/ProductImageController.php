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
    private function isManagedImage(?string $key): bool
    {
        return $key !== null && preg_match(
            '/^products\/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|jpeg|png|webp)$/i',
            $key
        ) === 1;
    }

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

            [$product, $oldKey] = DB::transaction(
                function () use ($id, $key) {
                    $product = Product::lockForUpdate()
                        ->findOrFail($id);

                    $oldKey = $product->product_image;

                    $product->product_image = $key;
                    $product->save();

                    return [$product, $oldKey];
                }
            );
        } catch (Throwable $exception) {
            try {
                if (!Product::where(
                    'product_image',
                    $key
                )->exists()) {
                    $disk->delete($key);
                }
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            report($exception);

            return response()->json([
                'message' => 'Unable to upload product image.',
            ], 500);
        }

        // Clean up the previous image only after
        // the database transaction succeeds.
        if (
            config('filesystems.disks.r2.delete_replaced_images', false) &&
            $oldKey !== $key &&
            $this->isManagedImage($oldKey) &&
            !Product::where(
                'product_image',
                $oldKey
            )->exists()
        ) {
            $disk->delete($oldKey);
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
        $key = 'products/' . $filename;

        abort_unless(
            $this->isManagedImage($key),
            404
        );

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
