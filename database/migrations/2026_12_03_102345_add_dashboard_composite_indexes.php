<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['doctor_id', 'appointment_date', 'status'], 'appointments_doc_date_status_idx');
            $table->index(['appointment_date', 'status'], 'appointments_date_status_idx');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['status', 'issued_at'], 'invoices_status_issued_at_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['paid_at', 'method'], 'payments_paid_at_method_idx');
        });

        Schema::table('admissions', function (Blueprint $table) {
            $table->index(['status', 'ward_id'], 'admissions_status_ward_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_doc_date_status_idx');
            $table->dropIndex('appointments_date_status_idx');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_status_issued_at_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_paid_at_method_idx');
        });

        Schema::table('admissions', function (Blueprint $table) {
            $table->dropIndex('admissions_status_ward_idx');
        });
    }
};
