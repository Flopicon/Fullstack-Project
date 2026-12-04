<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');

        config([
            'filesystems.disks.r2.delete_replaced_images' => false,
        ]);
    }

    private function loginAsAdmin(): void
    {
        Sanctum::actingAs(
            User::where('role', 'admin')->firstOrFail()
        );
    }

    private function loginAsCustomer(): void
    {
        Sanctum::actingAs(
            User::where('role', 'customer')->firstOrFail()
        );
    }

    private function product(): Product
    {
        return Product::firstOrFail();
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'product.png',
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWZkAAAAASUVORK5CYII='
            )
        );
    }

    private function existingImage(Product $product): string
    {
        $key = 'products/' . Str::uuid() . '.png';

        $image = $this->image();

        Storage::disk('r2')->put(
            $key,
            file_get_contents($image->getPathname())
        );

        $product->product_image = $key;
        $product->save();

        return $key;
    }

    public function test_admin_can_upload_product_image(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $response = $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        );

        $response->assertCreated()
            ->assertJsonPath('data.product_id', $product->id);

        $key = $response->json('data.product_image');

        $this->assertStringStartsWith('products/', $key);

        $this->assertTrue(Storage::disk('r2')->exists($key));

        $this->assertSame(
            $key,
            $product->fresh()->product_image
        );
    }

    public function test_customer_cannot_upload_product_image(): void
    {
        $this->loginAsCustomer();

        $product = $this->product();

        $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertForbidden();

        $this->assertEmpty(
            Storage::disk('r2')->allFiles()
        );
    }

    public function test_guest_cannot_upload_product_image(): void
    {
        $product = $this->product();

        $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertUnauthorized();

        $this->assertEmpty(
            Storage::disk('r2')->allFiles()
        );
    }

    public function test_invalid_file_format_is_rejected(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $this->postJson(
            "/api/admin/products/{$product->id}/image",
            [
                'image' => UploadedFile::fake()
                    ->create('document.pdf', 100, 'application/pdf'),
            ]
        )->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertEmpty(
            Storage::disk('r2')->allFiles()
        );
    }

    public function test_oversized_image_is_rejected(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $this->postJson(
            "/api/admin/products/{$product->id}/image",
            [
                'image' => $this->image()->size(5121),
            ]
        )->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertEmpty(
            Storage::disk('r2')->allFiles()
        );
    }

    public function test_nonexistent_product_returns_not_found(): void
    {
        $this->loginAsAdmin();

        $id = Product::max('id') + 1;

        $this->postJson(
            "/api/admin/products/{$id}/image",
            ['image' => $this->image()]
        )->assertNotFound();

        $this->assertEmpty(
            Storage::disk('r2')->allFiles()
        );
    }

    public function test_product_image_is_publicly_accessible(): void
    {
        $product = $this->product();

        $key = $this->existingImage($product);

        $filename = basename($key);

        $response = $this->get(
            "/api/product-images/{$filename}"
        );

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame(
            Storage::disk('r2')->get($key),
            $response->streamedContent()
        );
    }

    public function test_nonexistent_image_returns_not_found(): void
    {
        $filename = Str::uuid() . '.png';

        $this->get(
            "/api/product-images/{$filename}"
        )->assertNotFound();
    }

    public function test_invalid_image_filename_is_rejected(): void
    {
        $this->get(
            '/api/product-images/private-document.pdf'
        )->assertNotFound();
    }

    public function test_product_update_cannot_assign_image_reference(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $originalImage = $product->product_image;

        $this->putJson(
            "/api/admin/products/{$product->id}",
            [
                'product_image' => 'products/' . Str::uuid() . '.png',
            ]
        )->assertUnprocessable()
            ->assertJsonValidationErrors('product_image');

        $this->assertSame(
            $originalImage,
            $product->fresh()->product_image
        );
    }

    public function test_product_creation_cannot_assign_image_reference(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $this->postJson('/api/admin/products', [
            'name' => 'Test Product',
            'category_id' => $product->category_id,
            'brand_id' => $product->brand_id,
            'price' => 15,
            'stock' => 10,
            'product_image' => 'products/' . Str::uuid() . '.png',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('product_image');
    }

    public function test_old_image_is_preserved_when_cleanup_is_disabled(): void
    {
        $this->loginAsAdmin();

        $product = $this->product();

        $oldKey = $this->existingImage($product);

        $response = $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertCreated();

        $newKey = $response->json('data.product_image');

        $this->assertNotSame($oldKey, $newKey);

        $this->assertTrue(Storage::disk('r2')->exists($oldKey));
        $this->assertTrue(Storage::disk('r2')->exists($newKey));

        $this->assertSame(
            $newKey,
            $product->fresh()->product_image
        );
    }

    public function test_unreferenced_old_image_is_deleted_when_cleanup_is_enabled(): void
    {
        $this->loginAsAdmin();

        config([
            'filesystems.disks.r2.delete_replaced_images' => true,
        ]);

        $product = $this->product();

        $oldKey = $this->existingImage($product);

        $response = $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertCreated();

        $newKey = $response->json('data.product_image');

        $this->assertFalse(Storage::disk('r2')->exists($oldKey));
        $this->assertTrue(Storage::disk('r2')->exists($newKey));

        $this->assertSame(
            $newKey,
            $product->fresh()->product_image
        );
    }

    public function test_shared_image_is_not_deleted(): void
    {
        $this->loginAsAdmin();

        config([
            'filesystems.disks.r2.delete_replaced_images' => true,
        ]);

        $product = $this->product();

        $oldKey = $this->existingImage($product);

        $otherProduct = Product::where(
            'id',
            '!=',
            $product->id
        )->firstOrFail();

        $otherProduct->product_image = $oldKey;
        $otherProduct->save();

        $response = $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertCreated();

        $newKey = $response->json('data.product_image');

        $this->assertTrue(Storage::disk('r2')->exists($oldKey));
        $this->assertTrue(Storage::disk('r2')->exists($newKey));

        $this->assertSame(
            $oldKey,
            $otherProduct->fresh()->product_image
        );
    }

    public function test_legacy_image_is_not_deleted(): void
    {
        $this->loginAsAdmin();

        config([
            'filesystems.disks.r2.delete_replaced_images' => true,
        ]);

        $product = $this->product();

        $oldKey = 'legacy-product.png';

        Storage::disk('r2')->put($oldKey, 'legacy image');

        $product->product_image = $oldKey;
        $product->save();

        $this->postJson(
            "/api/admin/products/{$product->id}/image",
            ['image' => $this->image()]
        )->assertCreated();

        $this->assertTrue(Storage::disk('r2')->exists($oldKey));
    }
}
