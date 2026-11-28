<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows Admin and Accountant to manage services while other roles have read-only access', function () {
    $this->seed(DatabaseSeeder::class);

    $accountant = User::factory()->create();
    $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail());

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    // Receptionist can list and filter seeded services -> 200
    $this->actingAs($receptionist)
        ->getJson('/api/v1/services?category=bed')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    // Receptionist cannot create -> 403
    $this->actingAs($receptionist)
        ->postJson('/api/v1/services', [
            'code' => 'LAB-CBC',
            'name' => 'Complete Blood Count',
            'category' => 'laboratory',
            'price' => 1200.00,
        ])
        ->assertForbidden();

    // Accountant can create, update, and delete -> 201 / 200 / 204
    $created = $this->actingAs($accountant)
        ->postJson('/api/v1/services', [
            'code' => 'LAB-CBC',
            'name' => 'Complete Blood Count',
            'category' => 'laboratory',
            'price' => 1200.00,
            'tax_rate' => 5.00,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'LAB-CBC')
        ->assertJsonPath('data.price', '1200.00');

    $serviceId = $created->json('data.id');

    $this->actingAs($accountant)
        ->patchJson("/api/v1/services/{$serviceId}", ['price' => 1350.00])
        ->assertOk()
        ->assertJsonPath('data.price', '1350.00');

    $this->actingAs($accountant)
        ->deleteJson("/api/v1/services/{$serviceId}")
        ->assertNoContent();
});
