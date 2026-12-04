<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Services\PaymentReceiptService;
use Tests\TestCase;

class PaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'receipt.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWZkAAAAASUVORK5CYII=')
        );
    }

    private function customer(int $id = 2): void
    {
        Sanctum::actingAs(User::findOrFail($id));
    }

    private function admin(): void
    {
        Sanctum::actingAs(User::findOrFail(1));
    }

    private function checkout(string $method = 'qr'): int
    {
        $this->customer();

        return $this->postJson('/api/checkout', [
            'address_id' => 2,
            'payment_method' => $method,
        ])->assertCreated()->json('data.id');
    }

    private function submit(int $id): void
    {
        $this->customer();

        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])
            ->assertOk();
    }

    private function verify(int $id): void
    {
        $this->admin();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/verify",
            ['received_amount' => '79.00']
        )->assertOk();
    }

    private function stock(): array
    {
        return Product::orderBy('id')
            ->pluck('stock', 'id')
            ->all();
    }

    public function test_qr_checkout_has_expiration(): void
    {
        $this->freezeTime();

        $id = $this->checkout();

        $order = Order::findOrFail($id);
        $payment = $order->payments;

        $this->assertNotNull($payment->expires_at);

        $this->assertEquals(
            $order->ordered_at->copy()->addMinutes(30),
            $payment->expires_at
        );
    }

    public function test_cod_has_no_expiration(): void
    {
        $id = $this->checkout('cod');

        $this->assertNull(
            Order::findOrFail($id)->payments->expires_at
        );
    }

    public function test_qr_submission_is_idempotent(): void
    {
        $id = $this->checkout();

        $this->submit($id);

        $payment = Order::findOrFail($id)->payments;
        $submittedAt = $payment->payment_submitted_at;
        $key = $payment->receipt_key;
        $this->assertNotNull($key);

        $this->assertNotNull($submittedAt);

        $this->travel(5)->minutes();

        $this->submit($id);

        $this->assertSame($key, $payment->fresh()->receipt_key);
        $this->assertCount(1, Storage::disk('r2')->allFiles("payment-receipts/{$id}"));

        $this->assertEquals(
            $submittedAt,
            $payment->fresh()->payment_submitted_at
        );

        $this->assertSame(
            'pending',
            $payment->fresh()->payment_status->value
        );
    }

    public function test_foreign_order_submission_is_blocked(): void
    {
        $id = $this->checkout();

        $this->customer(3);

        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])
            ->assertNotFound();
    }

    public function test_cod_submission_is_blocked(): void
    {
        $id = $this->checkout('cod');

        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(409);
    }

    public function test_expired_submission_is_blocked(): void
    {
        $id = $this->checkout();

        $this->travel(31)->minutes();

        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])
            ->assertStatus(409);
    }

    public function test_customer_cannot_verify_payment(): void
    {
        $id = $this->checkout();

        $this->submit($id);

        $this->postJson(
            "/api/admin/orders/{$id}/payment/verify",
            ['received_amount' => '79.00']
        )->assertForbidden();
    }

    public function test_unsubmitted_payment_cannot_be_verified(): void
    {
        $id = $this->checkout();

        $this->admin();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/verify",
            ['received_amount' => '79.00']
        )->assertStatus(409);
    }

    public function test_incorrect_payment_amount_is_rejected(): void
    {
        $id = $this->checkout();

        $this->submit($id);
        $this->admin();

        foreach (['78.99', '79.01', '79.001'] as $amount) {
            $this->postJson(
                "/api/admin/orders/{$id}/payment/verify",
                ['received_amount' => $amount]
            )->assertUnprocessable();
        }

        $this->assertSame(
            'pending',
            Order::findOrFail($id)->payments->payment_status->value
        );
    }

    public function test_qr_verification_confirms_order(): void
    {
        $id = $this->checkout();

        $this->submit($id);

        $stock = $this->stock();

        $this->verify($id);

        $order = Order::findOrFail($id);

        $this->assertSame('confirmed', $order->status->value);
        $this->assertSame(
            'paid',
            $order->payments->payment_status->value
        );

        $this->assertNotNull($order->payments->paid_at);
        $this->assertNull($order->payments->expires_at);

        $this->assertSame($stock, $this->stock());

        $paidAt = $order->payments->paid_at;

        $this->travel(5)->minutes();

        $this->verify($id);

        $this->assertEquals(
            $paidAt,
            $order->fresh()->payments->paid_at
        );
    }

    public function test_rejection_opens_retry_window(): void
    {
        $this->freezeTime();

        $id = $this->checkout();

        $this->submit($id);

        $stock = $this->stock();

        $this->travel(10)->minutes();

        $this->admin();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/reject"
        )->assertOk();

        $order = Order::findOrFail($id);
        $payment = $order->payments;

        $this->assertSame('pending', $order->status->value);
        $this->assertSame('failed', $payment->payment_status->value);
        $oldKey = $payment->receipt_key;
        $this->assertNull($payment->payment_submitted_at);

        $this->assertEquals(
            now()->addMinutes(30)->startOfSecond(),
            $payment->expires_at
        );

        $this->assertSame($stock, $this->stock());

        $this->submit($id);

        $this->assertNotSame($oldKey, $payment->fresh()->receipt_key);
        $this->assertTrue(Storage::disk('r2')->exists($oldKey));

        $this->assertSame(
            'pending',
            $payment->fresh()->payment_status->value
        );

        $this->verify($id);

        $this->assertSame(
            'confirmed',
            $order->fresh()->status->value
        );
    }

    public function test_unpaid_qr_cannot_be_confirmed(): void
    {
        $id = $this->checkout();

        $this->admin();

        $this->patchJson(
            "/api/admin/orders/{$id}/status",
            ['status' => 'confirmed']
        )->assertStatus(409);
    }

    public function test_cod_full_order_lifecycle(): void
    {
        $id = $this->checkout('cod');

        $stock = $this->stock();

        $this->admin();

        foreach ([
            'confirmed',
            'processing',
            'out_for_delivery',
            'delivered',
        ] as $status) {
            $this->patchJson(
                "/api/admin/orders/{$id}/status",
                ['status' => $status]
            )->assertOk()
                ->assertJsonPath('data.status', $status);

            $expectedPayment = in_array($status, [
                'out_for_delivery',
                'delivered',
            ]) ? 'paid' : 'pending';

            $this->assertSame(
                $expectedPayment,
                Order::findOrFail($id)
                    ->payments->payment_status->value
            );
        }

        $this->assertNotNull(
            Order::findOrFail($id)->payments->paid_at
        );

        $this->assertSame($stock, $this->stock());
    }

    public function test_invalid_order_transition_is_blocked(): void
    {
        $id = $this->checkout('cod');

        $this->admin();

        $this->patchJson(
            "/api/admin/orders/{$id}/status",
            ['status' => 'delivered']
        )->assertStatus(409);
    }

    public function test_cancellation_restores_stock_only_once(): void
    {
        $before = $this->stock();

        $id = $this->checkout();

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath(
                'data.payments.payment_status',
                'cancelled'
            );

        $this->assertSame($before, $this->stock());

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertOk();

        $this->assertSame($before, $this->stock());
    }

    public function test_foreign_order_cancellation_is_blocked(): void
    {
        $id = $this->checkout();

        $this->customer(3);

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertNotFound();
    }

    public function test_submitted_payment_cannot_be_cancelled(): void
    {
        $id = $this->checkout();

        $this->submit($id);

        $stock = $this->stock();

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertStatus(409);

        $this->admin();

        $this->postJson("/api/admin/orders/{$id}/cancel")
            ->assertStatus(409);

        $this->assertSame($stock, $this->stock());
    }

    public function test_dispatched_order_cannot_be_cancelled(): void
    {
        $id = $this->checkout('cod');

        $this->admin();

        foreach ([
            'confirmed',
            'processing',
            'out_for_delivery',
        ] as $status) {
            $this->patchJson(
                "/api/admin/orders/{$id}/status",
                ['status' => $status]
            )->assertOk();
        }

        $stock = $this->stock();

        $this->postJson("/api/admin/orders/{$id}/cancel")
            ->assertStatus(409);

        $this->assertSame($stock, $this->stock());
    }

    public function test_paid_cancellation_and_refund(): void
    {
        $before = $this->stock();

        $id = $this->checkout();

        $this->submit($id);
        $this->verify($id);

        $this->postJson("/api/admin/orders/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath(
                'data.payments.payment_status',
                'paid'
            );

        $this->assertSame($before, $this->stock());

        $this->postJson(
            "/api/admin/orders/{$id}/payment/refund"
        )->assertUnprocessable();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/refund",
            ['refund_confirmed' => true]
        )->assertOk()
            ->assertJsonPath(
                'data.payments.payment_status',
                'refunded'
            );

        $payment = Order::findOrFail($id)->payments;

        $this->assertNotNull($payment->refunded_at);
        $this->assertNotNull($payment->paid_at);

        $refundedAt = $payment->refunded_at;

        $this->travel(5)->minutes();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/refund",
            ['refund_confirmed' => true]
        )->assertOk();

        $this->assertEquals(
            $refundedAt,
            $payment->fresh()->refunded_at
        );

        $this->assertSame($before, $this->stock());
    }

    public function test_unpaid_order_cannot_be_refunded(): void
    {
        $id = $this->checkout();

        $this->admin();

        $this->postJson("/api/admin/orders/{$id}/cancel")
            ->assertOk();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/refund",
            ['refund_confirmed' => true]
        )->assertStatus(409);
    }

    public function test_expiration_command_restores_stock(): void
    {
        // Keep the historical failed QR fixture out of this test.
        $fixture = Order::findOrFail(8)->payments;
        $fixture->expires_at = now()->addDay();
        $fixture->save();

        $before = $this->stock();

        $id = $this->checkout();

        $this->travel(31)->minutes();

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $order = Order::findOrFail($id);

        $this->assertSame('cancelled', $order->status->value);

        $this->assertSame(
            'cancelled',
            $order->payments->payment_status->value
        );

        $this->assertSame($before, $this->stock());

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $this->assertSame($before, $this->stock());
    }

    public function test_submitted_payment_does_not_expire(): void
    {
        $id = $this->checkout();

        $this->submit($id);

        $this->travel(31)->minutes();

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $order = Order::findOrFail($id);

        $this->assertSame('pending', $order->status->value);

        $this->assertSame(
            'pending',
            $order->payments->payment_status->value
        );

        $this->assertNotNull(
            $order->payments->payment_submitted_at
        );
    }

    public function test_cod_order_does_not_expire(): void
    {
        $id = $this->checkout('cod');

        $this->travel(60)->minutes();

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $this->assertSame(
            'pending',
            Order::findOrFail($id)->status->value
        );
    }

    public function test_rejected_payment_expires_after_retry_window(): void
    {
        $id = $this->checkout();

        $this->submit($id);
        $this->admin();

        $this->postJson(
            "/api/admin/orders/{$id}/payment/reject"
        )->assertOk();

        $this->travel(31)->minutes();

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $order = Order::findOrFail($id);

        $this->assertSame('cancelled', $order->status->value);

        $this->assertSame(
            'cancelled',
            $order->payments->payment_status->value
        );
    }

    public function test_receipt_is_required(): void
    {
        $id = $this->checkout();
        $this->postJson("/api/orders/{$id}/payment/submit")
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    }

    public function test_invalid_receipt_is_rejected(): void
    {
        $id = $this->checkout();
        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    }

    public function test_oversized_receipt_is_rejected(): void
    {
        $id = $this->checkout();
        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt()->size(5121),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    }

    public function test_receipt_is_stored_privately(): void
    {
        $id = $this->checkout();
        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.payments.has_receipt', true)
            ->assertJsonMissingPath('data.payments.receipt_key');
        $key = Order::findOrFail($id)->payments->receipt_key;
        $this->assertNotNull($key);
        $this->assertTrue(Storage::disk('r2')->exists($key));
    }

    public function test_owner_can_download_receipt(): void
    {
        $id = $this->checkout();
        $this->submit($id);
        $this->get("/api/orders/{$id}/payment/receipt")
            ->assertOk()->assertDownload("receipt-{$id}.png");
    }

    public function test_admin_can_download_receipt(): void
    {
        $id = $this->checkout();
        $this->submit($id);
        $this->admin();
        $this->get("/api/orders/{$id}/payment/receipt")
            ->assertOk()->assertDownload("receipt-{$id}.png");
    }

    public function test_foreign_customer_cannot_download_receipt(): void
    {
        $id = $this->checkout();
        $this->submit($id);
        $this->customer(3);
        $this->getJson("/api/orders/{$id}/payment/receipt")->assertNotFound();
    }

    public function test_guest_cannot_download_receipt(): void
    {
        $this->getJson('/api/orders/1/payment/receipt')->assertUnauthorized();
    }

    public function test_missing_receipt_returns_not_found(): void
    {
        $id = $this->checkout();
        $this->getJson("/api/orders/{$id}/payment/receipt")->assertNotFound();
    }

    public function test_upload_failure_does_not_submit_payment(): void
    {
        $id = $this->checkout();
        $this->mock(PaymentReceiptService::class, function ($mock) {
            $mock->shouldReceive('store')->once()
                ->andThrow(new \RuntimeException('Simulated storage failure'));
        });
        $this->post("/api/orders/{$id}/payment/submit", [
            'receipt' => $this->receipt(),
        ], ['Accept' => 'application/json'])->assertStatus(500);
        $payment = Order::findOrFail($id)->payments;
        $this->assertNull($payment->receipt_key);
        $this->assertNull($payment->payment_submitted_at);
        $this->assertSame('pending', $payment->payment_status->value);
    }

    public function test_legacy_submission_without_receipt_cannot_be_verified(): void
    {
        $id = $this->checkout();
        $payment = Order::findOrFail($id)->payments;
        $payment->payment_submitted_at = now();
        $payment->save();
        $this->admin();
        $this->postJson("/api/admin/orders/{$id}/payment/verify", [
            'received_amount' => '79.00',
        ])->assertStatus(409);
        $this->postJson("/api/admin/orders/{$id}/payment/reject")->assertOk();
        $this->submit($id);
        $this->verify($id);
    }
}
