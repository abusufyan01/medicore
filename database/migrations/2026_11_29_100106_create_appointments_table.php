<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('appointment_number', 30)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('booked_by')->constrained('users')->restrictOnDelete();
            $table->date('appointment_date')->index();
            $table->time('start_time');
            $table->time('end_time');
            $table->string('type', 30)->default('in_person'); // in_person, follow_up, telemedicine
            $table->string('status', 30)->default('pending_payment')->index(); // pending_payment, confirmed, checked_in, in_progress, completed, cancelled, no_show, expired
            $table->boolean('is_active')->nullable()->default(true);
            $table->decimal('consultation_fee_snapshot', 12, 2);
            $table->timestamp('hold_expires_at')->nullable()->index();
            $table->text('reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Enforces one active booking per doctor/date/start_time; NULL is_active releases the slot
            $table->unique(
                ['doctor_id', 'appointment_date', 'start_time', 'is_active'],
                'appointments_doctor_slot_active_unique'
            );

            $table->index(['patient_id', 'appointment_date', 'status'], 'appointments_patient_date_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
