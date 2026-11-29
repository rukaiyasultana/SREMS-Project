<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyRecommendationAreaFilterTest extends TestCase
{
    use RefreshDatabase;

    private function createProperty(
        User $creator,
        string $code,
        string $location,
        string $status = 'available'
    ): Property {
        return Property::create([
            'property_code' => $code,
            'property_name' => 'Area Filter Test Property ' . $code,
            'project_name' => 'Area Filter Test Project',
            'property_type' => 'apartment',
            'location' => $location,
            'size_sqft' => 1200,
            'price' => 5000000,
            'status' => $status,
            'created_by' => $creator->id,
        ]);
    }

    public function test_recommendations_only_include_available_properties_in_the_selected_area(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $mirpur = $this->createProperty(
            $admin,
            'AREA-MIRPUR-001',
            'Mirpur, Dhaka'
        );

        $mirpurVariation = $this->createProperty(
            $admin,
            'AREA-MIRPUR-002',
            ' mIrPuR , Dhaka'
        );

        $this->createProperty(
            $admin,
            'AREA-MIRPUR10-001',
            'Mirpur 10, Dhaka'
        );

        $this->createProperty(
            $admin,
            'AREA-UTTARA-001',
            'Uttara, Dhaka'
        );

        $this->createProperty(
            $admin,
            'AREA-RESERVED-001',
            'Mirpur, Dhaka',
            'reserved'
        );

        $this->createProperty(
            $admin,
            'AREA-SOLD-001',
            'Mirpur, Dhaka',
            'sold'
        );

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/recommendations/properties', [
                'location' => 'Mirpur',
            ]);

        $response->assertOk();

        $returnedIds = collect(
            $response->json('recommendations')
        )->pluck('id')->all();

        $this->assertContains($mirpur->id, $returnedIds);
        $this->assertContains($mirpurVariation->id, $returnedIds);

        $this->assertCount(2, $returnedIds);
    }

    public function test_soft_deleted_properties_are_not_recommended(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'user']);

        $activeProperty = $this->createProperty(
            $admin,
            'AREA-ACTIVE-001',
            'Mirpur, Dhaka'
        );

        $deletedProperty = $this->createProperty(
            $admin,
            'AREA-DELETED-001',
            'Mirpur, Dhaka'
        );

        $deletedProperty->delete();

        $response = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/recommendations/properties', [
                'location' => 'Mirpur',
            ]);

        $response->assertOk();

        $returnedIds = collect(
            $response->json('recommendations')
        )->pluck('id')->all();

        $this->assertContains($activeProperty->id, $returnedIds);
        $this->assertNotContains($deletedProperty->id, $returnedIds);
    }

    public function test_location_is_required_for_property_recommendations(): void
    {
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/recommendations/properties', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['location']);
    }

    public function test_only_customers_can_access_property_recommendations(): void
    {
        foreach (['admin', 'authority', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user, 'sanctum')
                ->postJson('/api/recommendations/properties', [
                    'location' => 'Mirpur',
                ])
                ->assertForbidden();
        }
    }
}