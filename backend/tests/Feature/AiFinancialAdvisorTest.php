<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiFinancialAdvisorTest extends TestCase
{
    use RefreshDatabase;

    private function assessmentPayload(array $overrides = []): array
    {
        return array_merge([
            'monthly_income' => 1500000,
            'current_savings' => 6000000,
            'daily_expenses' => 1000,
            'other_monthly_expenses' => 20000,
            'has_existing_loan' => 'no',
            'existing_loan_balance' => 0,
            'monthly_loan_installment' => 0,
            'available_down_payment' => 6000000,
            'preferred_location' => 'Mirpur, Dhaka',
            'property_type' => 'apartment',
            'required_size_sqft' => 1200,
            'bedrooms' => 3,
            'maximum_budget' => 9000000,
            'preferred_features' => 'Parking, lift',
        ], $overrides);
    }

    private function createAdvisorProperty(
        User $admin,
        string $code,
        string $location = 'Mirpur, Dhaka',
        array $overrides = []
    ): Property {
        return Property::create(array_merge([
            'property_code' => $code,
            'property_name' => 'AI Advisor Test Property ' . $code,
            'project_name' => 'AI Advisor Test Project',
            'property_type' => 'apartment',
            'location' => $location,
            'size_sqft' => 1450,
            'bedrooms' => 3,
            'min_down_payment_percentage' => 60,
            'approved_installment_months' => 12,
            'price' => 8500000,
            'status' => 'available',
            'created_by' => $admin->id,
        ], $overrides));
    }

    public function test_customer_receives_only_affordable_properties_from_the_selected_area(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $matchingProperty = $this->createAdvisorProperty(
            $admin,
            'AI-MIRPUR-001'
        );

        $this->createAdvisorProperty(
            $admin,
            'AI-UTTARA-001',
            'Uttara, Dhaka'
        );

        $this->createAdvisorProperty(
            $admin,
            'AI-MIRPUR10-001',
            'Mirpur 10, Dhaka'
        );

        $this->createAdvisorProperty(
            $admin,
            'AI-RESERVED-001',
            'Mirpur, Dhaka',
            ['status' => 'reserved']
        );

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/ai-advisor/assess', $this->assessmentPayload());

        $response->assertOk()
            ->assertJsonPath('counts.recommended', 1)
            ->assertJsonPath('financial_summary.disposable_income', 1450000);

        $returnedIds = collect($response->json('recommendations'))
            ->pluck('id')
            ->all();

        $this->assertSame([$matchingProperty->id], $returnedIds);

        $recommendation = $response->json('recommendations.0');

        $this->assertSame(8, $recommendation['recommended_installment_months']);
        $this->assertEquals(
            425000.00,
            $recommendation['recommended_monthly_installment']
        );
        $this->assertEquals(
            5100000,
            $recommendation['required_down_payment']
        );
    }

    public function test_properties_without_verified_payment_terms_are_not_recommended(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $this->createAdvisorProperty(
            $admin,
            'AI-TERMS-MISSING-001',
            'Mirpur, Dhaka',
            [
                'min_down_payment_percentage' => null,
                'approved_installment_months' => null,
            ]
        );

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/ai-advisor/assess', $this->assessmentPayload());

        $response->assertOk()
            ->assertJsonPath('counts.recommended', 0)
            ->assertJsonPath('counts.missing_or_unverified_payment_terms', 1)
            ->assertJsonCount(0, 'recommendations');
    }

    public function test_property_is_not_recommended_when_down_payment_is_insufficient(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $this->createAdvisorProperty($admin, 'AI-DOWNPAYMENT-001');

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/ai-advisor/assess', $this->assessmentPayload([
                'available_down_payment' => 4000000,
            ]));

        $response->assertOk()
            ->assertJsonPath('counts.recommended', 0)
            ->assertJsonPath('counts.insufficient_down_payment', 1)
            ->assertJsonCount(0, 'recommendations')
            ->assertJsonCount(1, 'down_payment_suggestions');

        $suggestion = $response->json('down_payment_suggestions.0');

        $this->assertEquals(5100000, $suggestion['suggested_required_down_payment']);
        $this->assertEquals(4000000, $suggestion['customer_available_down_payment']);
        $this->assertEquals(1100000, $suggestion['additional_down_payment_needed']);
        $this->assertEquals(3400000, $suggestion['suggested_remaining_balance']);
        $this->assertSame(8, $suggestion['suggested_installment_months']);
        $this->assertEquals(425000, $suggestion['suggested_monthly_installment']);
    }

    public function test_only_customers_can_access_the_ai_financial_advisor(): void
    {
        foreach (['admin', 'authority', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user, 'sanctum')
                ->postJson('/api/ai-advisor/assess', $this->assessmentPayload())
                ->assertForbidden();
        }
    }

    public function test_required_assessment_fields_are_validated(): void
    {
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/ai-advisor/assess', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'monthly_income',
                'available_down_payment',
                'preferred_location',
                'property_type',
                'required_size_sqft',
                'bedrooms',
                'maximum_budget',
            ]);
    }

    public function test_soft_deleted_properties_are_not_recommended(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $property = $this->createAdvisorProperty(
            $admin,
            'AI-DELETED-001'
        );

        $property->delete();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/ai-advisor/assess', $this->assessmentPayload());

        $response->assertOk()
            ->assertJsonPath('counts.area_and_requirement_matches', 0)
            ->assertJsonCount(0, 'recommendations');
    }
}