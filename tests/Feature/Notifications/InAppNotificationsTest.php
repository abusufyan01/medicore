<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Notifications\Models\Notification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists only own notifications with unread_count, marks single and all as read, and blocks cross-user access', function () {
    $this->seed(DatabaseSeeder::class);

    $patientRole = Role::where('name', 'patient')->firstOrFail();

    $userA = User::factory()->create();
    $userA->roles()->attach($patientRole);

    $userB = User::factory()->create();
    $userB->roles()->attach($patientRole);

    $n1 = Notification::create([
        'user_id' => $userA->id,
        'event_key' => 'appointment.booked',
        'channel' => 'email',
        'recipient_email' => $userA->email,
        'subject' => 'Appointment Confirmed — APT-2026-000001',
        'body' => 'Your appointment is confirmed.',
        'status' => Notification::STATUS_SENT,
    ]);

    $n2 = Notification::create([
        'user_id' => $userA->id,
        'event_key' => 'payment.paid',
        'channel' => 'email',
        'recipient_email' => $userA->email,
        'subject' => 'Payment Receipt — PAY-2026-000001',
        'body' => 'Payment received.',
        'status' => Notification::STATUS_SENT,
    ]);

    $n3 = Notification::create([
        'user_id' => $userA->id,
        'event_key' => 'appointment.reminder_24h',
        'channel' => 'sms',
        'recipient_phone' => '03001112233',
        'subject' => 'SMS Reminder',
        'body' => 'Reminder for tomorrow.',
        'status' => Notification::STATUS_SENT,
    ]);

    $otherUserNotification = Notification::create([
        'user_id' => $userB->id,
        'event_key' => 'account.created',
        'channel' => 'email',
        'recipient_email' => $userB->email,
        'subject' => 'Welcome',
        'body' => 'Welcome to MediCore.',
        'status' => Notification::STATUS_SENT,
    ]);

    // 1. User A sees only their own 3 notifications with unread_count = 3
    $listRes = $this->actingAs($userA)
        ->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.unread_count', 3);

    expect(collect($listRes->json('data'))->pluck('id')->all())
        ->toBe([$n3->id, $n2->id, $n1->id]);

    // 2. User A cannot mark User B's notification as read -> 403 FORBIDDEN
    $this->actingAs($userA)
        ->postJson("/api/v1/notifications/{$otherUserNotification->id}/read")
        ->assertForbidden();

    // 3. User A marks n1 as read -> unread_count drops from 3 to 2
    $this->actingAs($userA)
        ->postJson("/api/v1/notifications/{$n1->id}/read")
        ->assertOk()
        ->assertJsonPath('data.notification.is_read', true)
        ->assertJsonPath('data.unread_count', 2);

    expect($n1->fresh()?->read_at)->not->toBeNull();

    // 4. Filter unread_only=1 returns the 2 remaining unread items
    $this->actingAs($userA)
        ->getJson('/api/v1/notifications?unread_only=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.unread_count', 2);

    // 5. Mark all read -> unread_count becomes 0 (and User B's notification stays untouched)
    $this->actingAs($userA)
        ->postJson('/api/v1/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('data.marked_read_count', 2)
        ->assertJsonPath('data.unread_count', 0);

    expect($otherUserNotification->fresh()?->read_at)->toBeNull();
});
