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

    public function test_calculate_marks_unsupported_government_services_combination(): void
    {
        $result = AccountingTotalsCalculator::calculate([
            'sale_category' => 'services',
            'is_government' => true,
            'items' => [['product_name' => 'Consulting', 'quantity' => 1, 'unit_price' => '112.00']],
        ], 'inclusive');

        $this->assertNotNull($result);
        $this->assertFalse($result['government_combination_supported']);
        $this->assertNull($result['withholding_cents']);
        $this->assertNull($result['amount_due_cents']);
        $this->assertSame(200, $result['withholding_2307_cents']);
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
