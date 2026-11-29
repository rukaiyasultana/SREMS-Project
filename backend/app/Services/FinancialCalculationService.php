<?php

namespace App\Services;

use InvalidArgumentException;

class FinancialCalculationService
{
    public function evaluate(
        array $assessment,
        float $propertyPrice,
        int $installmentMonths,
        float $minimumDownPaymentPercentage = 60.0,
        ?float $downPaymentToUse = null
    ): array {
        if (!is_finite($propertyPrice) || $propertyPrice <= 0) {
            throw new InvalidArgumentException('Property price must be greater than zero.');
        }

        if ($installmentMonths < 1 || $installmentMonths > 12) {
            throw new InvalidArgumentException('Installment duration must be between 1 and 12 months.');
        }

        if (
            !is_finite($minimumDownPaymentPercentage) ||
            $minimumDownPaymentPercentage < 60 ||
            $minimumDownPaymentPercentage > 100
        ) {
            throw new InvalidArgumentException('Minimum down payment percentage must be between 60 and 100.');
        }

        $monthlyIncome = $this->amount($assessment, 'monthly_income');
        $currentSavings = $this->amount($assessment, 'current_savings');
        $dailyExpenses = $this->amount($assessment, 'daily_expenses');
        $otherMonthlyExpenses = $this->amount($assessment, 'other_monthly_expenses');
        $availableDownPayment = $this->amount($assessment, 'available_down_payment');

        $hasExistingLoan = ($assessment['has_existing_loan'] ?? 'no') === 'yes';

        $existingLoanBalance = $hasExistingLoan
            ? $this->amount($assessment, 'existing_loan_balance')
            : 0.0;

        $monthlyLoanInstallment = $hasExistingLoan
            ? $this->amount($assessment, 'monthly_loan_installment')
            : 0.0;

        $monthlyLivingExpenses = ($dailyExpenses * 30) + $otherMonthlyExpenses;

        $disposableIncome = $monthlyIncome
            - $monthlyLivingExpenses
            - $monthlyLoanInstallment;

        $maxAffordableMonthlyInstallment = max(0, $disposableIncome) * 0.30;

        $minimumDownPayment = $propertyPrice
            * ($minimumDownPaymentPercentage / 100);

        $downPaymentToUse = $downPaymentToUse ?? min($availableDownPayment, $propertyPrice);

        if (
            !is_finite($downPaymentToUse) ||
            $downPaymentToUse < 0 ||
            $downPaymentToUse > $availableDownPayment ||
            $downPaymentToUse > $propertyPrice
        ) {
            throw new InvalidArgumentException(
                'Recommended down payment cannot exceed the customer available amount or property price.'
            );
        }

        $remainingBalance = max(0, $propertyPrice - $downPaymentToUse);
        $monthlyInstallment = $remainingBalance / $installmentMonths;

        $downPaymentSufficient = $availableDownPayment >= $minimumDownPayment;

        $monthlyInstallmentAffordable = $disposableIncome > 0
            && $monthlyInstallment <= $maxAffordableMonthlyInstallment;

        $affordable = $downPaymentSufficient && $monthlyInstallmentAffordable;

        return [
            'monthly_income' => round($monthlyIncome, 2),
            'current_savings' => round($currentSavings, 2),
            'monthly_living_expenses' => round($monthlyLivingExpenses, 2),
            'existing_loan_balance' => round($existingLoanBalance, 2),
            'existing_loan_installment' => round($monthlyLoanInstallment, 2),
            'disposable_income' => round($disposableIncome, 2),
            'max_affordable_monthly_installment' => round($maxAffordableMonthlyInstallment, 2),
            'property_price' => round($propertyPrice, 2),
            'minimum_down_payment_percentage' => round($minimumDownPaymentPercentage, 2),
            'minimum_down_payment' => round($minimumDownPayment, 2),
            'available_down_payment' => round($availableDownPayment, 2),
            'down_payment_to_use' => round($downPaymentToUse, 2),
            'remaining_balance' => round($remainingBalance, 2),
            'installment_months' => $installmentMonths,
            'monthly_installment' => round($monthlyInstallment, 2),
            'down_payment_sufficient' => $downPaymentSufficient,
            'monthly_installment_affordable' => $monthlyInstallmentAffordable,
            'affordable' => $affordable,
        ];
    }

    private function amount(array $assessment, string $field): float
    {
        $value = $assessment[$field] ?? 0;

        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
            throw new InvalidArgumentException(
                "The {$field} value must be a non-negative number."
            );
        }

        return (float) $value;
    }
}