<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [
                self::Confirmed,
                self::Cancelled,
            ],
            self::Confirmed => [
                self::Processing,
                self::Cancelled,
            ],
            self::Processing => [
                self::OutForDelivery,
                self::Cancelled,
            ],
            self::OutForDelivery => [
                self::Delivered,
            ],
            self::Delivered,
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array(
            $status,
            $this->allowedTransitions(),
            true
        );
    }
}