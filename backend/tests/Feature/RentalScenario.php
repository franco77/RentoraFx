<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;

/** Datos mínimos de un alquiler para las pruebas de cobros y permisos. */
trait RentalScenario
{
    private Organization $organization;

    private User $owner;

    private User $tenant;

    private Property $property;

    private Lease $lease;

    private function rental(array $lease = []): void
    {
        $this->organization = Organization::create([
            'name' => 'Rentora Test', 'country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid',
        ]);
        $this->owner = $this->user('owner');
        $this->tenant = $this->user('tenant');
        $this->property = $this->property($this->owner, 'MAD-001');
        $this->lease = $this->lease($this->property, $this->tenant, 'CTR-001', $lease);
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create([
            'organization_id' => $this->organization->id, 'role' => $role, 'password' => 'ValidPassword!123', ...$attributes,
        ]);
    }

    private function property(User $owner, string $code): Property
    {
        return Property::create([
            'organization_id' => $this->organization->id, 'owner_id' => $owner->id, 'code' => $code, 'name' => "Piso {$code}",
            'type' => 'apartment', 'status' => 'rented', 'address_line' => 'Calle Mayor 1', 'city' => 'Madrid', 'country' => 'ES',
        ]);
    }

    private function lease(Property $property, User $tenant, string $code, array $attributes = []): Lease
    {
        return Lease::create([
            'organization_id' => $this->organization->id, 'property_id' => $property->id, 'tenant_id' => $tenant->id, 'code' => $code,
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'monthly_rent_minor' => 100000, 'deposit_minor' => 200000,
            'billing_day' => 5, 'currency' => 'EUR', 'status' => 'active', ...$attributes,
        ])->fresh();
    }

    private function invoice(array $attributes = []): Invoice
    {
        return Invoice::create([
            'organization_id' => $this->organization->id, 'lease_id' => $this->lease->id, 'code' => 'REC-001', 'period' => '2026-06-01',
            'issued_at' => '2026-06-01', 'due_at' => '2026-06-05', 'subtotal_minor' => 100000, 'tax_minor' => 0, 'late_fee_minor' => 0,
            'total_minor' => 100000, 'balance_minor' => 100000, 'currency' => 'EUR', 'status' => 'pending', ...$attributes,
        ]);
    }

    private function openSession(User $user): array
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'ValidPassword!123', 'organization_id' => $user->organization_id,
        ])->assertOk()->json();
    }

    private function as(User $user): static
    {
        return $this->withToken($this->openSession($user)['access_token']);
    }
}
