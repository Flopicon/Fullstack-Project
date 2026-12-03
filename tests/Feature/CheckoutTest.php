<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authenticate(int $userId = 2): void
    {
        Sanctum::actingAs(
            User::findOrFail($userId)
        );
    }

    private function checkoutPayload(array $overrides = []): array
    {
        return array_replace([
            'address_id' => 2,
            'payment_method' => 'qr',
        ], $overrides);
    }

    private function databaseState(): array
    {
        return [
            'orders' => Order::count(),
            'order_items' => OrderItem::count(),
            'payments' => Payment::count(),
            'stock' => Product::orderBy('id')
                ->pluck('stock', 'id')->all(),
            'cart_items' => CartItem::orderBy('id')
                ->get()->toArray(),
        ];
    }

    public static function paymentMethods(): array
    {
        return [
            'QR payment' => ['qr'],
            'Cash on delivery' => ['cod'],
        ];
    }

    #[DataProvider('paymentMethods')]
    public function test_successful_checkout(string $method): void
    {
        $this->authenticate();

        $before = $this->databaseState();

        $response = $this->postJson(
            '/api/checkout',
            $this->checkoutPayload([
                'payment_method' => $method,
            ])
        );

        $response->assertCreated()
            ->assertJsonPath('data.user_id', 2)
            ->assertJsonPath('data.address_id', 2)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.subtotal', '78.00')
            ->assertJsonPath('data.delivery_fee', '1.00')
            ->assertJsonPath('data.total_amount', '79.00')
            ->assertJsonCount(3, 'data.order_items')
            ->assertJsonPath(
                'data.payments.payment_method',
                $method
            )
            ->assertJsonPath(
                'data.payments.payment_status',
                'pending'
            )
            ->assertJsonPath(
                'data.payments.total_amount',
                '79.00'
            );

        $order = Order::findOrFail(
            $response->json('data.id')
        );

        $this->assertDatabaseCount(
            'orders',
            $before['orders'] + 1
        );

        $this->assertDatabaseCount(
            'order_items',
            $before['order_items'] + 3
        );

        $this->assertDatabaseCount(
            'payments',
            $before['payments'] + 1
        );

        $expectedItems = [
            2 => [1, '20.00'],
            4 => [2, '18.00'],
            6 => [1, '22.00'],
        ];

        foreach ($expectedItems as $productId => $expected) {
            [$quantity, $price] = $expected;

            $product = Product::findOrFail($productId);

            $this->assertDatabaseHas('order_items', [
                'order_id' => $order->id,
                'product_id' => $productId,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'price' => $price,
            ]);

            $this->assertSame(
                $before['stock'][$productId] - $quantity,
                $product->stock
            );
        }

        $address = Address::findOrFail(2);

        foreach ([
            'recipient_name',
            'phone',
            'address_line',
            'city',
            'province',
            'postal_code',
        ] as $field) {
            $this->assertSame(
                $address->{$field},
                $order->delivery_address[$field]
            );
        }

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'payment_method' => $method,
            'payment_status' => 'pending',
            'total_amount' => '79.00',
            'paid_at' => null,
            'payment_submitted_at' => null,
            'refunded_at' => null,
        ]);

        $this->assertDatabaseMissing('cart_items', [
            'cart_id' => 2,
        ]);

        $this->assertDatabaseHas('carts', [
            'id' => 2,
            'user_id' => 2,
        ]);

        $this->assertDatabaseHas('cart_items', [
            'cart_id' => 3,
            'product_id' => 7,
            'quantity' => 4,
        ]);
    }

    public function test_guest_cannot_checkout(): void
    {
        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertUnauthorized();

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_admin_cannot_checkout(): void
    {
        $this->authenticate(1);

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload([
                'address_id' => 1,
            ])
        )->assertForbidden();

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public static function invalidPayloads(): array
    {
        return [
            'foreign address' => [
                ['address_id' => 3],
                'address_id',
            ],
            'nonexistent address' => [
                ['address_id' => 999999],
                'address_id',
            ],
            'invalid payment method' => [
                ['payment_method' => 'card'],
                'payment_method',
            ],
            'missing address' => [
                ['address_id' => null],
                'address_id',
            ],
            'missing payment method' => [
                ['payment_method' => null],
                'payment_method',
            ],
            'forged user' => [
                ['user_id' => 3],
                'user_id',
            ],
            'forged cart' => [
                ['cart_id' => 3],
                'cart_id',
            ],
            'forged price' => [
                ['price' => '0.01'],
                'price',
            ],
            'forged subtotal' => [
                ['subtotal' => '0.01'],
                'subtotal',
            ],
            'forged delivery fee' => [
                ['delivery_fee' => '0.00'],
                'delivery_fee',
            ],
            'forged total' => [
                ['total_amount' => '0.01'],
                'total_amount',
            ],
            'forged payment status' => [
                ['payment_status' => 'paid'],
                'payment_status',
            ],
            'forged order status' => [
                ['status' => 'delivered'],
                'status',
            ],
            'forged order items' => [
                ['order_items' => []],
                'order_items',
            ],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_checkout_is_rejected(
        array $overrides,
        string $field
    ): void {
        $this->authenticate();

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload($overrides)
        )->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_empty_cart_is_rejected(): void
    {
        $this->authenticate(5);

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload([
                'address_id' => 5,
            ])
        )->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_missing_cart_is_rejected(): void
    {
        $this->authenticate(5);

        Cart::where('user_id', 5)->delete();

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload([
                'address_id' => 5,
            ])
        )->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_inactive_product_is_rejected(): void
    {
        $this->authenticate();

        Product::findOrFail(4)->update([
            'is_active' => false,
        ]);

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_insufficient_stock_is_rejected(): void
    {
        $this->authenticate();

        Product::findOrFail(4)->update([
            'stock' => 1,
        ]);

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_repeated_checkout_is_rejected(): void
    {
        $this->authenticate();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertCreated();

        $before = $this->databaseState();

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_checkout_rolls_back_after_failure(): void
    {
        $this->authenticate();

        $before = $this->databaseState();

        Payment::creating(function () {
            throw new RuntimeException(
                'Simulated payment creation failure.'
            );
        });

        $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertStatus(500);

        $this->assertSame(
            $before,
            $this->databaseState()
        );
    }

    public function test_order_snapshots_remain_unchanged(): void
    {
        $this->authenticate();

        $response = $this->postJson(
            '/api/checkout',
            $this->checkoutPayload()
        )->assertCreated();

        $order = Order::findOrFail(
            $response->json('data.id')
        );

        $snapshot = $order->delivery_address;

        $item = $order->order_items()
            ->where('product_id', 2)
            ->firstOrFail();

        $originalName = $item->product_name;
        $originalPrice = $item->price;

        Product::findOrFail(2)->update([
            'name' => 'Updated product name',
            'price' => '99.00',
        ]);

        Address::findOrFail(2)->update([
            'address_line' => 'Updated address',
        ]);

        $this->assertSame(
            $snapshot,
            $order->fresh()->delivery_address
        );

        $this->assertSame(
            $originalName,
            $item->fresh()->product_name
        );

        $this->assertSame(
            $originalPrice,
            $item->fresh()->price
        );

        $this->assertSame(
            '79.00',
            $order->fresh()->total_amount
        );
    }
}