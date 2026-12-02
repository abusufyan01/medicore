<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->string('admission_number', 30)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('admitting_doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('ward_id')->constrained('wards')->restrictOnDelete();
            $table->foreignId('bed_id')->constrained('beds')->restrictOnDelete();
            $table->foreignId('admitted_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('admitted')->index(); // admitted, discharged, cancelled
            $table->unsignedBigInteger('active_bed_key')->nullable()->unique('admissions_active_bed_key_unique');
            $table->unsignedBigInteger('active_patient_key')->nullable()->unique('admissions_active_patient_key_unique');
            $table->timestamp('admitted_at')->useCurrent();
            $table->timestamp('discharged_at')->nullable();
            $table->string('admission_reason', 255);
            $table->string('diagnosis_on_admission', 255)->nullable();
            $table->text('discharge_summary')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['admitting_doctor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admissions');
    }
};
