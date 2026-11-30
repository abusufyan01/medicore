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
            $table->unsignedInteger('token_number')->nullable()->after('status');
            $table->timestamp('checked_in_at')->nullable()->after('confirmed_at');
            $table->foreignId('checked_in_by')
                ->nullable()
                ->after('checked_in_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('no_show_at')->nullable()->after('cancelled_at');

            $table->unique(
                ['doctor_id', 'appointment_date', 'token_number'],
                'appointments_doctor_date_token_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique('appointments_doctor_date_token_unique');
            $table->dropConstrainedForeignId('checked_in_by');
            $table->dropColumn(['token_number', 'checked_in_at', 'no_show_at']);
        });
    }
};
