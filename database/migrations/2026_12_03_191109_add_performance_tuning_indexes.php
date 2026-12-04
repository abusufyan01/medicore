<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->index(['patient_id', 'started_at'], 'consultations_patient_started_idx');
            $table->index(['doctor_id', 'status'], 'consultations_doctor_status_idx');
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->index(['patient_id', 'issued_at'], 'prescriptions_patient_issued_idx');
        });

        Schema::table('medical_records', function (Blueprint $table) {
            $table->index(['patient_id', 'recorded_date'], 'medical_records_patient_date_idx');
        });

        Schema::table('beds', function (Blueprint $table) {
            $table->index(['ward_id', 'is_active', 'status'], 'beds_ward_active_status_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['auditable_type', 'auditable_id'], 'audit_logs_auditable_idx');
            $table->index(['is_break_glass', 'created_at'], 'audit_logs_break_glass_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->dropIndex('consultations_patient_started_idx');
            $table->dropIndex('consultations_doctor_status_idx');
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropIndex('prescriptions_patient_issued_idx');
        });

        Schema::table('medical_records', function (Blueprint $table) {
            $table->dropIndex('medical_records_patient_date_idx');
        });

        Schema::table('beds', function (Blueprint $table) {
            $table->dropIndex('beds_ward_active_status_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_auditable_idx');
            $table->dropIndex('audit_logs_break_glass_created_idx');
        });
    }
};
