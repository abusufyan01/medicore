<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Auth\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeWardActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('allows Admin CRUD on wards and beds, blocks non-Admin mutations, and reports accurate availability by ward', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $doctor = makeWardActor('doctor');
    $receptionist = makeWardActor('receptionist');

    // 1. Non-Admin cannot create wards or beds -> 403
    $this->actingAs($doctor)
        ->postJson('/api/v1/wards', [
            'code' => 'WARD-TEST',
            'name' => 'Unauthorized Ward',
            'type' => 'private',
            'daily_rate' => 10000,
        ])
        ->assertForbidden();

    // 2. Admin creates a Private Suite ward and 3 beds
    $wardRes = $this->actingAs($admin)
        ->postJson('/api/v1/wards', [
            'code' => 'WARD-PVT-C',
            'name' => 'Private Executive Suites C',
            'type' => 'private',
            'floor' => '4th Floor',
            'daily_rate' => 12000.00,
        ])
        ->assertCreated()
        ->assertJsonPath('data.code', 'WARD-PVT-C');

    $wardId = (int) $wardRes->json('data.id');

    $b1 = $this->actingAs($admin)->postJson('/api/v1/beds', ['ward_id' => $wardId, 'bed_number' => 'PVT-C-01'])->assertCreated();
    $b2 = $this->actingAs($admin)->postJson('/api/v1/beds', ['ward_id' => $wardId, 'bed_number' => 'PVT-C-02', 'status' => 'occupied'])->assertCreated();
    $b3 = $this->actingAs($admin)->postJson('/api/v1/beds', ['ward_id' => $wardId, 'bed_number' => 'PVT-C-03', 'status' => 'maintenance'])->assertCreated();

    // 3. Cannot delete an occupied bed -> 409 INVALID_STATE
    $occupiedBedId = (int) $b2->json('data.id');
    $this->actingAs($admin)
        ->deleteJson("/api/v1/beds/{$occupiedBedId}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // 4. GET /beds/availability?ward_id=... returns exact counts & only available beds
    $availRes = $this->actingAs($receptionist)
        ->getJson("/api/v1/beds/availability?ward_id={$wardId}")
        ->assertOk()
        ->assertJsonPath('data.summary.total_beds', 3)
        ->assertJsonPath('data.summary.available_beds', 1)
        ->assertJsonPath('data.summary.occupied_beds', 1)
        ->assertJsonPath('data.summary.maintenance_beds', 1)
        ->assertJsonPath('data.wards.0.available_beds.0.bed_number', 'PVT-C-01');

    // 5. Admin updates bed status to available and deletes clean beds & ward
    $this->actingAs($admin)->patchJson("/api/v1/beds/{$occupiedBedId}", ['status' => 'available'])->assertOk();
    $this->actingAs($admin)->deleteJson('/api/v1/beds/'.(int) $b1->json('data.id'))->assertNoContent();
    $this->actingAs($admin)->deleteJson("/api/v1/beds/{$occupiedBedId}")->assertNoContent();
    $this->actingAs($admin)->deleteJson('/api/v1/beds/'.(int) $b3->json('data.id'))->assertNoContent();
    $this->actingAs($admin)->deleteJson("/api/v1/wards/{$wardId}")->assertNoContent();

    expect(Ward::find($wardId))->toBeNull();
});
