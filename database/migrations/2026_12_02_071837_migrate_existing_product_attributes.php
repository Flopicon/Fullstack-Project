<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Populate brands
        $brands = [
            'skin1004' => 'SKIN1004',
            'anua' => 'Anua',
            'cosrx' => 'COSRX',
            'beauty-of-joseon' => 'Beauty of Joseon',
            'laneige' => 'Laneige',
            'isntree' => 'Isntree',
            'round-lab' => 'Round Lab',
            'some-by-mi' => 'Some By Mi',
            'torriden' => 'Torriden',
        ];

        foreach ($brands as $slug => $name) {
            DB::table('brands')->insert([
                'name' => $name,
                'slug' => $slug,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 2. Populate skin types
        $skinTypes = [
            'normal' => 'Normal',
            'dry' => 'Dry',
            'oily' => 'Oily',
            'combination' => 'Combination',
            'sensitive' => 'Sensitive',
        ];

        foreach ($skinTypes as $slug => $name) {
            DB::table('skin_types')->insert([
                'name' => $name,
                'slug' => $slug,
            ]);
        }

        // 3. Populate skin concerns
        $skinConcerns = [
            'acne-blemishes' => 'Acne & Blemishes',
            'dehydration' => 'Dehydration',
            'dark-spots-pigmentation' => 'Dark Spots & Pigmentation',
            'dullness' => 'Dullness',
            'excess-oil' => 'Excess Oil',
            'enlarged-pores' => 'Enlarged Pores',
            'redness-irritation' => 'Redness & Irritation',
            'fine-lines-wrinkles' => 'Fine Lines & Wrinkles',
            'damaged-skin-barrier' => 'Damaged Skin Barrier',
        ];

        foreach ($skinConcerns as $slug => $name) {
            DB::table('skin_concerns')->insert([
                'name' => $name,
                'slug' => $slug,
            ]);
        }

        // 4. Retrieve generated IDs
        $brandIds = DB::table('brands')->pluck('id', 'slug');
        $skinTypeIds = DB::table('skin_types')->pluck('id', 'slug');
        $concernIds = DB::table('skin_concerns')->pluck('id', 'slug');

        // 5. Define existing brand prefixes
        $brandPrefixes = [
            'skin 1004 ' => 'skin1004',
            'skin1004 ' => 'skin1004',
            'anua ' => 'anua',
            'cosrx ' => 'cosrx',
            'beauty of joseon ' => 'beauty-of-joseon',
            'laneige ' => 'laneige',
            'isntree ' => 'isntree',
            'round lab ' => 'round-lab',
            'some by mi ' => 'some-by-mi',
            'torriden ' => 'torriden',
        ];

        // 6. Define legacy skin type mapping
        $legacySkinTypes = [
            'all skin type' => [
                'normal',
                'dry',
                'oily',
                'combination',
                'sensitive',
            ],
            'normal skin' => ['normal'],
            'dry skin' => ['dry'],
            'oily skin' => ['oily'],
            'combination skin' => ['combination'],
            'sensitive skin' => ['sensitive'],
            'dehydrated skin' => [],
        ];

        // 7. Migrate existing products
        $products = DB::table('products')
            ->select('id', 'name', 'skin_type')
            ->get();

        foreach ($products as $product) {
            $brandSlug = null;
            $productName = strtolower(trim($product->name));

            foreach ($brandPrefixes as $prefix => $slug) {
                if (str_starts_with($productName, $prefix)) {
                    $brandSlug = $slug;
                    break;
                }
            }

            if ($brandSlug === null) {
                throw new \RuntimeException(
                    "Unknown brand for product {$product->id}: {$product->name}"
                );
            }

            DB::table('products')
                ->where('id', $product->id)
                ->update([
                    'brand_id' => $brandIds[$brandSlug],
                ]);

            $legacyType = strtolower(
                trim($product->skin_type ?? '')
            );

            if ($legacyType === '') {
                continue;
            }

            if (!array_key_exists($legacyType, $legacySkinTypes)) {
                throw new \RuntimeException(
                    "Unknown skin type for product {$product->id}: {$product->skin_type}"
                );
            }

            foreach ($legacySkinTypes[$legacyType] as $slug) {
                DB::table('product_skin_type')->insert([
                    'product_id' => $product->id,
                    'skin_type_id' => $skinTypeIds[$slug],
                ]);
            }

            if ($legacyType === 'dehydrated skin') {
                DB::table('product_skin_concern')->insert([
                    'product_id' => $product->id,
                    'skin_concern_id' => $concernIds['dehydration'],
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('product_skin_concern')->delete();
        DB::table('product_skin_type')->delete();

        DB::table('products')->update([
            'brand_id' => null,
        ]);

        DB::table('skin_concerns')->delete();
        DB::table('skin_types')->delete();
        DB::table('brands')->delete();
    }
};