<?php

namespace Tests\Unit;

use App\Services\FinancialCalculationService;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FinancialCalculationServiceTest extends TestCase
{
    private FinancialCalculationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new FinancialCalculationService();
    }

    public function test_calculates_order_totals(): void
    {
        $result = $this->service->calculateOrderTotals([
            ['unit_price' => '18.50', 'quantity' => 2],
            ['unit_price' => '21.00', 'quantity' => 1],
        ]);

        $this->assertSame([
            'subtotal' => '58.00',
            'delivery_fee' => '1.00',
            'total_amount' => '59.00',
        ], $result);
    }

    #[DataProvider('validLineTotals')]
    public function test_calculates_line_total(
        string $price,
        int $quantity,
        string $expected
    ): void {
        $this->assertSame(
            $expected,
            $this->service->calculateLineTotal($price, $quantity)
        );
    }

    public static function validLineTotals(): array
    {
        return [
            'normal price' => ['18.50', 2, '37.00'],
            'decimal precision' => ['0.10', 3, '0.30'],
            'zero price' => ['0.00', 5, '0.00'],
            'whole number' => ['10', 2, '20.00'],
            'single decimal' => ['10.5', 2, '21.00'],
            'maximum unit price' => [
                '99999999.99', 1, '99999999.99'
            ],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function test_rejects_invalid_price(string $price): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculateLineTotal($price, 1);
    }

    public static function invalidPrices(): array
    {
        return [
            'negative' => ['-10.00'],
            'too many decimals' => ['10.001'],
            'non-numeric' => ['abc'],
            'empty' => [''],
            'NaN' => ['NaN'],
            'scientific notation' => ['1e3'],
            'above maximum' => ['100000000.00'],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_rejects_invalid_quantity(int $quantity): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculateLineTotal('10.00', $quantity);
    }

    public static function invalidQuantities(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'above integer limit' => [2147483648],
        ];
    }

    public function test_rejects_empty_order(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculateOrderTotals([]);
    }

    public function test_rejects_line_total_overflow(): void
    {
        $this->expectException(OverflowException::class);

        $this->service->calculateLineTotal('99999999.99', 101);
    }

    public function test_rejects_subtotal_overflow(): void
    {
        $this->expectException(OverflowException::class);

        $this->service->calculateOrderTotals([
            ['unit_price' => '99999999.99', 'quantity' => 60],
            ['unit_price' => '99999999.99', 'quantity' => 60],
        ]);
    }

    public function test_rejects_delivery_fee_overflow(): void
    {
        $this->expectException(OverflowException::class);

        $this->service->calculateOrderTotals([
            ['unit_price' => '99999999.99', 'quantity' => 100],
            ['unit_price' => '0.99', 'quantity' => 1],
        ]);
    }

    public function test_applies_delivery_fee_to_free_products(): void
    {
        $this->assertSame([
            'subtotal' => '0.00',
            'delivery_fee' => '1.00',
            'total_amount' => '1.00',
        ], $this->service->calculateOrderTotals([
            ['unit_price' => '0.00', 'quantity' => 1],
        ]));
    }
}