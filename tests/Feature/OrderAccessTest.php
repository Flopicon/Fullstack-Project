<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderAccessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public static function protectedEndpoints(): array
    {
        return [
            ['/api/orders'],
            ['/api/orders/1'],
            ['/api/orderItem'],
            ['/api/orderItem/1'],
            ['/api/payment'],
            ['/api/payment/1'],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function test_guest_access_is_blocked(
        string $endpoint
    ): void {
        $this->getJson($endpoint)
            ->assertUnauthorized();
    }

    public function test_customer_can_only_view_own_orders(): void
    {
        Sanctum::actingAs(User::findOrFail(2));

        $response = $this->getJson('/api/orders')
            ->assertOk();

        $orders = $response->json('data');

        $this->assertNotEmpty($orders);

        foreach ($orders as $order) {
            $this->assertEquals(2, $order['user_id']);
        }

        $ownOrder = Order::where('user_id', 2)
            ->firstOrFail();

        $foreignOrder = Order::where('user_id', '!=', 2)
            ->firstOrFail();

        $this->getJson("/api/orders/{$ownOrder->id}")
            ->assertOk();

        $this->getJson("/api/orders/{$foreignOrder->id}")
            ->assertNotFound();
    }

    public function test_customer_cannot_bypass_order_filter(): void
    {
        Sanctum::actingAs(User::findOrFail(2));

        $response = $this->getJson('/api/orders?user_id=3')
            ->assertOk();

        foreach ($response->json('data') as $order) {
            $this->assertEquals(2, $order['user_id']);
        }
    }

    public function test_customer_can_only_view_own_payments(): void
    {
        Sanctum::actingAs(User::findOrFail(2));

        $ownPayment = Payment::whereHas(
            'orders',
            fn ($query) => $query->where('user_id', 2)
        )->firstOrFail();

        $foreignPayment = Payment::whereHas(
            'orders',
            fn ($query) => $query->where('user_id', '!=', 2)
        )->firstOrFail();

        $response = $this->getJson('/api/payment')
            ->assertOk();

        $this->assertNotEmpty($response->json());

        foreach ($response->json() as $payment) {
            $order = Order::findOrFail(
                $payment['order_id']
            );

            $this->assertEquals(2, $order->user_id);
        }

        $this->getJson("/api/payment/{$ownPayment->id}")
            ->assertOk();

        $this->getJson("/api/payment/{$foreignPayment->id}")
            ->assertNotFound();
    }

    public function test_customer_cannot_access_order_item_api(): void
    {
        Sanctum::actingAs(User::findOrFail(2));

        $this->getJson('/api/orderItem')
            ->assertForbidden();

        $this->getJson('/api/orderItem/1')
            ->assertForbidden();
    }

    public function test_admin_can_view_all_records(): void
    {
        Sanctum::actingAs(User::findOrFail(1));

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('total', Order::count());

        $this->getJson('/api/orders/1')
            ->assertOk();

        $this->getJson('/api/orderItem')
            ->assertOk();

        $this->getJson('/api/orderItem/1')
            ->assertOk();

        $this->getJson('/api/payment')
            ->assertOk()
            ->assertJsonCount(Payment::count());

        $this->getJson('/api/payment/1')
            ->assertOk();
    }

    public static function legacyWriteEndpoints(): array
    {
        return [
            ['POST', '/api/orders'],
            ['PUT', '/api/orders/1'],
            ['PATCH', '/api/orders/1'],
            ['DELETE', '/api/orders/1'],
            ['POST', '/api/orderItem'],
            ['PUT', '/api/orderItem/1'],
            ['DELETE', '/api/orderItem/1'],
            ['POST', '/api/payment'],
            ['PUT', '/api/payment/1'],
            ['DELETE', '/api/payment/1'],
        ];
    }

    #[DataProvider('legacyWriteEndpoints')]
    public function test_legacy_writes_are_disabled(
        string $method,
        string $endpoint
    ): void {
        Sanctum::actingAs(User::findOrFail(1));

        $this->json($method, $endpoint, [])
            ->assertStatus(405);
    }

    public static function invalidFilters(): array
    {
        return [
            ['sortBy=invalid_column'],
            ['sortDir=invalid'],
            ['limit=0'],
            ['limit=101'],
            ['user_id=invalid'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_order_filters_are_rejected(
        string $filter
    ): void {
        Sanctum::actingAs(User::findOrFail(1));

        $this->getJson("/api/orders?{$filter}")
            ->assertUnprocessable();
    }
}