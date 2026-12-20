<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\AccountingTotalsCalculator;
use Tests\TestCase;

class AccountingTotalsCalculatorTest extends TestCase
{
    public function test_money_to_cents_parses_valid_decimal_strings(): void
    {
        $this->assertSame(11200, AccountingTotalsCalculator::moneyToCents('112.00'));
        $this->assertSame(11250, AccountingTotalsCalculator::moneyToCents('112.5'));
        $this->assertSame(11205, AccountingTotalsCalculator::moneyToCents('112.05'));
        $this->assertSame(100, AccountingTotalsCalculator::moneyToCents('1'));
        $this->assertSame(100, AccountingTotalsCalculator::moneyToCents('001.00'));
        $this->assertSame(0, AccountingTotalsCalculator::moneyToCents('0.00'));
        $this->assertSame(999999999999999, AccountingTotalsCalculator::moneyToCents('9999999999999.99'));
    }

    public function test_money_to_cents_rejects_malformed_or_overflowing_values(): void
    {
        $invalid = [
            null,
            112.00,
            112,
            '112.005',
            '-5.00',
            '1,000.00',
            'abc',
            '',
            '12.34 ',
            ' 12.34',
            '1e3',
            '.5',
            '99999999999999.99',
        ];

        foreach ($invalid as $value) {
            $this->assertNull(
                AccountingTotalsCalculator::moneyToCents($value),
                'Should reject: '.var_export($value, true),
            );
        }
    }

    public function test_money_to_cents_honors_the_zero_allowed_flag(): void
    {
        $this->assertSame(0, AccountingTotalsCalculator::moneyToCents('0.00', true));
        $this->assertNull(AccountingTotalsCalculator::moneyToCents('0.00', false));
        $this->assertSame(1, AccountingTotalsCalculator::moneyToCents('0.01', false));
    }

    public function test_calculate_returns_null_for_unknown_vat_type_or_invalid_profile(): void
    {
        $validProfile = [
            'sale_category' => 'products',
            'is_government' => false,
            'items' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => '112.00']],
        ];

        $this->assertNull(AccountingTotalsCalculator::calculate($validProfile, 'standard'));
        $this->assertNull(AccountingTotalsCalculator::calculate(
            ['sale_category' => 'other', 'is_government' => false, 'items' => $validProfile['items']],
            'inclusive',
        ));
        $this->assertNull(AccountingTotalsCalculator::calculate(
            ['sale_category' => 'products', 'is_government' => 'yes', 'items' => $validProfile['items']],
            'inclusive',
        ));
        $this->assertNull(AccountingTotalsCalculator::calculate(
            ['sale_category' => 'products', 'is_government' => false, 'items' => []],
            'inclusive',
        ));
    }

    public function test_calculate_matches_the_ac06_reference_amounts(): void
    {
        $result = AccountingTotalsCalculator::calculate([
            'sale_category' => 'products',
            'is_government' => false,
            'items' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => '112.00']],
        ], 'inclusive');

        $this->assertNotNull($result);
        $this->assertSame(11200, $result['gross_cents']);
        $this->assertSame(1200, $result['vat_cents']);
        $this->assertSame(10000, $result['net_cents']);
        $this->assertSame(100, $result['withholding_2307_cents']);
        $this->assertSame(100, $result['withholding_cents']);
        $this->assertSame(11100, $result['amount_due_cents']);
        $this->assertTrue($result['government_combination_supported']);
    }

    public function test_government_sales_withhold_a_flat_six_percent(): void
    {
        foreach (['products', 'services'] as $category) {
            $result = $this->calculate('112.00', 'inclusive', $category, true);

            $this->assertTrue($result['government_combination_supported']);
            $this->assertSame(600, $result['withholding_cents']);
            $this->assertSame(10600, $result['amount_due_cents']);
        }
    }

    public function test_zero_rated_government_is_still_unsupported(): void
    {
        $result = $this->calculate('112.00', 'zero-rated', 'products', true);

        $this->assertFalse($result['government_combination_supported']);
        $this->assertNull($result['withholding_cents']);
        $this->assertNull($result['amount_due_cents']);
    }

    public function test_ac207_matches_the_ifixz_sample_invoices(): void
    {
        foreach ([
            // gross, VAT type, government, VAT, withholding, due
            ['236960.00', 'inclusive', false, 2538857, 211571, 23484429],
            ['279600.00', 'inclusive', false, 2995714, 249643, 27710357],
            ['399722.00', 'zero-rated', false, 0, 399722, 39572478],
            ['488970.00', 'inclusive', true, 5238964, 2619482, 46277518],
        ] as [$gross, $vatType, $government, $vat, $withholding, $due]) {
            $result = $this->calculate($gross, $vatType, 'products', $government);

            $this->assertSame($vat, $result['vat_cents'], $gross);
            $this->assertSame($withholding, $result['withholding_cents'], $gross);
            $this->assertSame($due, $result['amount_due_cents'], $gross);
        }
    }

    private function calculate(string $gross, string $vatType, string $category, bool $government): array
    {
        return AccountingTotalsCalculator::calculate([
            'sale_category' => $category,
            'is_government' => $government,
            'items' => [['product_name' => 'Item', 'quantity' => 1, 'unit_price' => $gross]],
        ], $vatType);
    }

    public function test_calculate_zero_rated_uses_gross_for_withholding(): void
    {
        $result = AccountingTotalsCalculator::calculate([
            'sale_category' => 'products',
            'is_government' => false,
            'items' => [['product_name' => 'Widget', 'quantity' => 1, 'unit_price' => '1000.00']],
        ], 'zero-rated');

        $this->assertNotNull($result);
        $this->assertSame(100000, $result['gross_cents']);
        $this->assertSame(0, $result['vat_cents']);
        $this->assertSame(100000, $result['net_cents']);
        $this->assertSame(1000, $result['withholding_2307_cents']);
        $this->assertSame(1000, $result['withholding_cents']);
        $this->assertSame(99000, $result['amount_due_cents']);
    }

    public function test_profile_is_valid_requires_category_and_boolean_flag(): void
    {
        $this->assertTrue(AccountingTotalsCalculator::profileIsValid([
            'sale_category' => 'products',
            'is_government' => false,
        ]));
        $this->assertTrue(AccountingTotalsCalculator::profileIsValid([
            'sale_category' => 'services',
            'is_government' => true,
        ]));

        $this->assertFalse(AccountingTotalsCalculator::profileIsValid([]));
        $this->assertFalse(AccountingTotalsCalculator::profileIsValid([
            'sale_category' => 'products',
        ]));
        $this->assertFalse(AccountingTotalsCalculator::profileIsValid([
            'sale_category' => 'products',
            'is_government' => 0,
        ]));
    }
}
