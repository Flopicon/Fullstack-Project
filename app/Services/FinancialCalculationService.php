<?php

namespace App\Services;

use InvalidArgumentException;
use OverflowException;

class FinancialCalculationService
{
    public const DELIVERY_FEE = '1.00';

    private const SCALE = 2;

    private const MAX_UNIT_PRICE = '99999999.99';

    private const MAX_ORDER_AMOUNT = '9999999999.99';

    public function calculateLineTotal(
        string $unitPrice,
        int $quantity
    ): string {
        if (
            !preg_match('/^\d+(\.\d{1,2})?$/D', $unitPrice)
            || bccomp($unitPrice, self::MAX_UNIT_PRICE, self::SCALE) > 0
        ) {
            throw new InvalidArgumentException('Invalid unit price.');
        }

        if ($quantity < 1 || $quantity > 2147483647) {
            throw new InvalidArgumentException('Invalid quantity.');
        }

        $total = bcmul(
            $unitPrice,
            (string) $quantity,
            self::SCALE
        );

        $this->validateAmountLimit($total);

        return $total;
    }

    public function calculateOrderTotals(array $items): array
    {
        if (empty($items)) {
            throw new InvalidArgumentException(
                'Cannot calculate totals for an empty order.'
            );
        }

        $subtotal = '0.00';

        foreach ($items as $item) {
            $lineTotal = $this->calculateLineTotal(
                $item['unit_price'],
                $item['quantity']
            );

            $subtotal = bcadd(
                $subtotal,
                $lineTotal,
                self::SCALE
            );

            $this->validateAmountLimit($subtotal);
        }

        $deliveryFee = self::DELIVERY_FEE;

        $totalAmount = bcadd(
            $subtotal,
            $deliveryFee,
            self::SCALE
        );

        $this->validateAmountLimit($totalAmount);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total_amount' => $totalAmount,
        ];
    }

    private function validateAmountLimit(string $amount): void
    {
        if (
            bccomp(
                $amount,
                self::MAX_ORDER_AMOUNT,
                self::SCALE
            ) > 0
        ) {
            throw new OverflowException(
                'Amount exceeds the supported monetary limit.'
            );
        }
    }
}
