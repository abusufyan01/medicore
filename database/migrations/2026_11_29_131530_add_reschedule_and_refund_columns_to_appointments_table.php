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
            $table->foreignId('rescheduled_from_id')
                ->nullable()
                ->after('booked_by')
                ->constrained('appointments')
                ->nullOnDelete();

            $table->foreignId('cancelled_by')
                ->nullable()
                ->after('confirmed_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->string('cancelled_by_side', 20)->nullable()->after('cancelled_by'); // patient, hospital
            $table->string('override_reason', 255)->nullable()->after('cancellation_reason');
            $table->decimal('refund_amount', 12, 2)->default(0.00)->after('override_reason');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropConstrainedForeignId('rescheduled_from_id');
            $table->dropColumn(['cancelled_by_side', 'override_reason', 'refund_amount']);
        });
    }
};
