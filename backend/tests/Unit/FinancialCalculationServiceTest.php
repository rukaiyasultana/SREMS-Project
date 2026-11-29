<?php

namespace Tests\Unit;

use App\Services\FinancialCalculationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FinancialCalculationServiceTest extends TestCase
{
    private FinancialCalculationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new FinancialCalculationService();
    }

    private function assessment(array $overrides = []): array
    {
        return array_merge([
            'monthly_income' => 100000,
            'current_savings' => 1000000,
            'daily_expenses' => 500,
            'other_monthly_expenses' => 10000,
            'has_existing_loan' => 'no',
            'existing_loan_balance' => 0,
            'monthly_loan_installment' => 0,
            'available_down_payment' => 600000,
        ], $overrides);
    }

    public function test_it_calculates_disposable_income_and_affordability_limit(): void
    {
        $result = $this->service->evaluate(
            $this->assessment(),
            1000000,
            12
        );

        $this->assertEquals(25000.00, $result['monthly_living_expenses']);
        $this->assertEquals(75000.00, $result['disposable_income']);
        $this->assertEquals(22500.00, $result['max_affordable_monthly_installment']);
    }

    public function test_it_applies_existing_loan_installment(): void
    {
        $result = $this->service->evaluate(
            $this->assessment([
                'has_existing_loan' => 'yes',
                'existing_loan_balance' => 200000,
                'monthly_loan_installment' => 10000,
            ]),
            1000000,
            12
        );

        $this->assertEquals(65000.00, $result['disposable_income']);
        $this->assertEquals(19500.00, $result['max_affordable_monthly_installment']);
    }

    public function test_it_calculates_sixty_percent_down_payment_and_twelve_month_installment(): void
    {
        $result = $this->service->evaluate(
            $this->assessment([
                'available_down_payment' => 3000000,
            ]),
            5000000,
            12
        );

        $this->assertEquals(3000000.00, $result['minimum_down_payment']);
        $this->assertEquals(2000000.00, $result['remaining_balance']);
        $this->assertEquals(166666.67, $result['monthly_installment']);
        $this->assertTrue($result['down_payment_sufficient']);
        $this->assertFalse($result['affordable']);
    }

    public function test_it_rejects_insufficient_down_payment(): void
    {
        $result = $this->service->evaluate(
            $this->assessment([
                'available_down_payment' => 500000,
            ]),
            1000000,
            12
        );

        $this->assertFalse($result['down_payment_sufficient']);
        $this->assertFalse($result['affordable']);
    }

    public function test_it_rejects_non_positive_disposable_income(): void
    {
        $result = $this->service->evaluate(
            $this->assessment([
                'monthly_income' => 20000,
                'daily_expenses' => 500,
                'other_monthly_expenses' => 10000,
            ]),
            1000000,
            12
        );

        $this->assertLessThanOrEqual(0, $result['disposable_income']);
        $this->assertFalse($result['monthly_installment_affordable']);
        $this->assertFalse($result['affordable']);
    }

    public function test_it_rejects_installment_duration_above_twelve_months(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->evaluate(
            $this->assessment(),
            1000000,
            13
        );
    }

    public function test_it_rejects_negative_financial_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->evaluate(
            $this->assessment([
                'monthly_income' => -1000,
            ]),
            1000000,
            12
        );
    }

    public function test_it_uses_only_the_required_down_payment_instead_of_all_available_funds(): void
    {
        $result = $this->service->evaluate(
            $this->assessment([
                'monthly_income' => 125000,
                'available_down_payment' => 8500000,
            ]),
            8500000,
            12,
            60.0,
            8140000
        );

        $this->assertEquals(8500000.00, $result['available_down_payment']);
        $this->assertEquals(8140000.00, $result['down_payment_to_use']);
        $this->assertEquals(360000.00, $result['remaining_balance']);
        $this->assertEquals(30000.00, $result['monthly_installment']);
        $this->assertTrue($result['affordable']);
    }}
