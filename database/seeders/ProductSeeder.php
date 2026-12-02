<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Product;
use App\Models\Brand;
use App\Models\SkinType;
use App\Models\SkinConcern;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $products =
            [
                [
                    'id' => 1,
                    'category_id'   => 1,
                    'name'          => 'Skin 1004 Madagascar Centella Ampoule',
                    'description'   => 'Soothing and calming facial ampoule with centella asiatica extract.',
                    'price'         => 18.50,
                    'stock'         => 45,
                    'product_image' => 'skin1004.jpg',
                    'brand_slug' => 'skin1004',
                    'skin_types' => ['normal', 'dry', 'oily', 'combination', 'sensitive'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 2,
                    'category_id'   => 1,
                    'name'          => 'Anua Heartleaf 77 Soothing Toner',
                    'description'   => 'Hydrating toner formulated with heartleaf extract to calm irritated skin.',
                    'price'         => 20.00,
                    'stock'         => 30,
                    'product_image' => 'anua_toner.jpg',
                    'brand_slug' => 'anua',
                    'skin_types' => ['sensitive'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 3,
                    'category_id'   => 1,
                    'name'          => 'Cosrx Advanced Snail 96 Mucin Power Essence',
                    'description'   => 'Nourishing essence that protects skin from moisture loss and improves elasticity.',
                    'price'         => 21.00,
                    'stock'         => 50,
                    'product_image' => 'cosrx_snail.jpg',
                    'brand_slug' => 'cosrx',
                    'skin_types' => ['dry'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 4,
                    'category_id'   => 1,
                    'name'          => 'Beauty of Joseon Relief Sun Rice + Probiotics',
                    'description'   => 'Lightweight and creamy organic sunscreen that provides comfortable sun protection.',
                    'price'         => 18.00,
                    'stock'         => 25,
                    'product_image' => 'boj_sunscreen.jpg',
                    'brand_slug' => 'beauty-of-joseon',
                    'skin_types' => ['combination'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 5,
                    'category_id'   => 2,
                    'name'          => 'Laneige Lip Sleeping Mask',
                    'description'   => 'Softens lips overnight by gently melting dead skin cells.',
                    'price'         => 24.00,
                    'stock'         => 40,
                    'product_image' => 'laneige_mask.jpg',
                    'brand_slug' => 'laneige',
                    'skin_types' => ['normal', 'dry', 'oily', 'combination', 'sensitive'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 6,
                    'category_id'   => 2,
                    'name'          => 'Isntree Hyaluronic Acid Watery Sun Gel',
                    'description'   => 'Moisturizing sunscreen infused with 8 types of hyaluronic acid.',
                    'price'         => 22.00,
                    'stock'         => 35,
                    'product_image' => 'isntree_sun.jpg',
                    'brand_slug' => 'isntree',
                    'skin_types' => ['dry'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 7,
                    'category_id'   => 2,
                    'name'          => 'Round Lab 107 Dokdo Toner',
                    'description'   => 'Fresh water toner that clears dead skin cells for smooth complexion.',
                    'price'         => 19.50,
                    'stock'         => 60,
                    'product_image' => 'roundlab_toner.jpg',
                    'brand_slug' => 'round-lab',
                    'skin_types' => ['sensitive'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 8,
                    'category_id'   => 3,
                    'name'          => 'Some By Mi AHA BHA PHA 30 Days Miracle Toner',
                    'description'   => 'Exfoliating toner designed to clear acne and blemishes.',
                    'price'         => 23.00,
                    'stock'         => 20,
                    'product_image' => 'somebymi_toner.jpg',
                    'brand_slug' => 'some-by-mi',
                    'skin_types' => ['oily'],
                    'skin_concerns' => [],
                ],
                [
                    'id' => 9,
                    'category_id'   => 3,
                    'name'          => 'Torriden Dive-In Low Molecular Hyaluronic Acid Serum',
                    'description'   => 'Deeply hydrating serum that absorbs quickly without stickiness.',
                    'price'         => 19.00,
                    'stock'         => 55,
                    'product_image' => 'torriden_serum.jpg',
                    'brand_slug' => 'torriden',
                    'skin_types' => [],
                    'skin_concerns' => ['dehydration'],
                ],
                [
                    'id' => 10,
                    'category_id'   => 3,
                    'name'          => 'COSRX Low Good Morning Gel Cleanser',
                    'description'   => 'Gentle daily cleanser with mild acidic formula for morning cleansing.',
                    'price'         => 12.00,
                    'stock'         => 70,
                    'product_image' => 'cosrx_cleanser.jpg',
                    'brand_slug' => 'cosrx',
                    'skin_types' => ['normal', 'dry', 'oily', 'combination', 'sensitive'],
                    'skin_concerns' => [],
                ],
            ];

        DB::transaction(function () use ($products) {
            $brands = Brand::pluck('id', 'slug');
            $skinTypes = SkinType::pluck('id', 'slug');
            $skinConcerns = SkinConcern::pluck('id', 'slug');

            foreach ($products as $data) {
                $brandId = $brands->get($data['brand_slug']);

                if ($brandId === null) {
                    throw new \RuntimeException(
                        "Unknown brand: {$data['brand_slug']}"
                    );
                }

                $typeIds = [];

                foreach ($data['skin_types'] as $slug) {
                    $id = $skinTypes->get($slug);

                    if ($id === null) {
                        throw new \RuntimeException(
                            "Unknown skin type: {$slug}"
                        );
                    }

                    $typeIds[] = $id;
                }

                $concernIds = [];

                foreach ($data['skin_concerns'] as $slug) {
                    $id = $skinConcerns->get($slug);

                    if ($id === null) {
                        throw new \RuntimeException(
                            "Unknown skin concern: {$slug}"
                        );
                    }

                    $concernIds[] = $id;
                }

                unset(
                    $data['brand_slug'],
                    $data['skin_types'],
                    $data['skin_concerns']
                );

                $data['brand_id'] = $brandId;

                $product = Product::create($data);

                $product->skinTypes()->sync($typeIds);
                $product->skinConcerns()->sync($concernIds);
            }
        });
    }
}
