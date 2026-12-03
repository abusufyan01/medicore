<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 60)->index(); // appointment.booked, payment.paid, appointment.rescheduled, appointment.cancelled, payment.refunded, account.created, auth.password_reset
            $table->string('channel', 20)->default('email')->index();
            $table->string('recipient_email', 255)->index();
            $table->string('subject', 255);
            $table->text('body');
            $table->string('status', 30)->default('queued')->index(); // queued, sent, failed
            $table->nullableMorphs('notifiable');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
