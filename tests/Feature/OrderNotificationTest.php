<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Jobs\SendOrderEmail;
use App\Jobs\SendTelegramMessage;
use App\Mail\OrderUpdateMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Mail::fake();

        config([
            'services.order_notifications.email' => true,
            'services.order_notifications.telegram' => true,
        ]);
    }

    private function checkout(string $method = 'qr')
    {
        Sanctum::actingAs(User::findOrFail(2));

        return $this->postJson('/api/checkout', [
            'address_id' => 2,
            'payment_method' => $method,
        ]);
    }

    public function test_cod_checkout_queues_notifications(): void
    {
        $response = $this->checkout('cod')
            ->assertCreated();

        $id = $response->json('data.id');

        Queue::assertPushed(
            SendOrderEmail::class,
            function ($job) use ($id) {
                return $job->email === User::findOrFail(2)->email
                    && $job->details['order_id'] === $id
                    && $job->details['total_amount'] === '79.00';
            }
        );

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertPushed(SendTelegramMessage::class, 1);
    }

    public function test_qr_checkout_queues_only_email(): void
    {
        $this->checkout()->assertCreated();

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_failed_checkout_does_not_notify(): void
    {
        Sanctum::actingAs(User::findOrFail(2));

        $this->postJson('/api/checkout', [
            'address_id' => 999999,
            'payment_method' => 'cod',
        ])->assertUnprocessable();

        Queue::assertNothingPushed();
    }

    public function test_disabled_notifications_are_not_queued(): void
    {
        config([
            'services.order_notifications.email' => false,
            'services.order_notifications.telegram' => false,
        ]);

        $this->checkout('cod')->assertCreated();

        Queue::assertNothingPushed();
    }

    public function test_email_can_be_disabled_independently(): void
    {
        config([
            'services.order_notifications.email' => false,
        ]);

        $this->checkout('cod')->assertCreated();

        Queue::assertNotPushed(SendOrderEmail::class);
        Queue::assertPushed(SendTelegramMessage::class, 1);
    }

    public function test_telegram_can_be_disabled_independently(): void
    {
        config([
            'services.order_notifications.telegram' => false,
        ]);

        $this->checkout('cod')->assertCreated();

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_repeated_cancellation_does_not_notify_twice(): void
    {
        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        Queue::fake();

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertOk();

        $this->postJson("/api/orders/{$id}/cancel")
            ->assertOk();

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_cod_delivery_notifications(): void
    {
        $id = $this->checkout('cod')
            ->assertCreated()
            ->json('data.id');

        Queue::fake();

        Sanctum::actingAs(User::findOrFail(1));

        foreach (
            [
                'confirmed',
                'processing',
                'out_for_delivery',
                'delivered',
            ] as $status
        ) {
            $this->patchJson(
                "/api/admin/orders/{$id}/status",
                ['status' => $status]
            )->assertOk();
        }

        Queue::assertPushed(SendOrderEmail::class, 2);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    private function emailDetails(): array
    {
        return [
            'subject' => 'Order #11 received - Prettier',
            'title' => 'Thank you for your order!',
            'message' => 'We have received your order.',
            'customer_name' => 'Test Customer',
            'order_id' => 11,
            'total_amount' => '79.00',
            'payment_method' => 'Cash on delivery',
            'order_status' => 'Pending',
            'payment_status' => 'Pending',
            'instructions' => 'Please prepare the total amount.',
        ];
    }

    public function test_email_job_sends_mailable(): void
    {
        $job = new SendOrderEmail(
            'customer@example.com',
            $this->emailDetails()
        );

        $job->handle();

        Mail::assertSent(
            OrderUpdateMail::class,
            function ($mail) {
                return $mail->hasTo('customer@example.com')
                    && $mail->details['order_id'] === 11;
            }
        );
    }

    public function test_email_template_renders(): void
    {
        $mail = new OrderUpdateMail(
            $this->emailDetails()
        );

        $mail->assertHasSubject(
            'Order #11 received - Prettier'
        );

        $mail->assertSeeInHtml('Test Customer');
        $mail->assertSeeInHtml('79.00');
        $mail->assertSeeInHtml('Cash on delivery');
    }
    private function submitReceipt(int $id): void
    {
        Storage::fake('r2');

        Sanctum::actingAs(User::findOrFail(2));

        $receipt = UploadedFile::fake()->createWithContent(
            'receipt.png',
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWZkAAAAASUVORK5CYII='
            )
        );

        $this->post(
            "/api/orders/{$id}/payment/submit",
            ['receipt' => $receipt],
            ['Accept' => 'application/json']
        )->assertOk();
    }

    public function test_receipt_submission_notifies_once(): void
    {
        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        Queue::fake();

        $this->submitReceipt($id);
        $this->submitReceipt($id);

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertPushed(SendTelegramMessage::class, 1);
    }

    public function test_payment_verification_notifies_once(): void
    {
        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        $this->submitReceipt($id);

        Queue::fake();

        Sanctum::actingAs(User::findOrFail(1));

        for ($i = 0; $i < 2; $i++) {
            $this->postJson(
                "/api/admin/orders/{$id}/payment/verify",
                ['received_amount' => '79.00']
            )->assertOk();
        }

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_payment_rejection_notifies_customer(): void
    {
        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        $this->submitReceipt($id);

        Queue::fake();

        Sanctum::actingAs(User::findOrFail(1));

        $this->postJson(
            "/api/admin/orders/{$id}/payment/reject"
        )->assertOk();

        Queue::assertPushed(
            SendOrderEmail::class,
            fn($job) =>
            $job->details['order_id'] === $id
                && $job->details['payment_status'] === 'Failed'
        );

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_payment_expiration_notifies_once(): void
    {
        $fixture = Order::findOrFail(8)->payments;
        $fixture->expires_at = now()->addDay();
        $fixture->save();

        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        Queue::fake();

        $this->travel(31)->minutes();

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        $this->artisan('payments:expire')
            ->assertExitCode(0);

        Queue::assertPushed(
            SendOrderEmail::class,
            fn($job) =>
            $job->details['order_id'] === $id
                && $job->details['order_status'] === 'Cancelled'
        );

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }

    public function test_refund_notifies_once(): void
    {
        $id = $this->checkout()
            ->assertCreated()
            ->json('data.id');

        $this->submitReceipt($id);

        Sanctum::actingAs(User::findOrFail(1));

        $this->postJson(
            "/api/admin/orders/{$id}/payment/verify",
            ['received_amount' => '79.00']
        )->assertOk();

        $this->postJson(
            "/api/admin/orders/{$id}/cancel"
        )->assertOk();

        Queue::fake();

        for ($i = 0; $i < 2; $i++) {
            $this->postJson(
                "/api/admin/orders/{$id}/payment/refund",
                ['refund_confirmed' => true]
            )->assertOk();
        }

        Queue::assertPushed(
            SendOrderEmail::class,
            fn($job) =>
            $job->details['order_id'] === $id
                && $job->details['payment_status'] === 'Refunded'
        );

        Queue::assertPushed(SendOrderEmail::class, 1);
        Queue::assertNotPushed(SendTelegramMessage::class);
    }
}
