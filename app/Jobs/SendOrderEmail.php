<?php

namespace App\Jobs;

use App\Mail\OrderUpdateMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendOrderEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public string $email,
        public array $details
    ) {}

    public function handle(): void
    {
        Mail::to($this->email)->send(
            new OrderUpdateMail($this->details)
        );
    }
}