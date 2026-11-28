<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('original_payment_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('payments')
                ->restrictOnDelete();

            $table->foreignId('approved_by')
                ->nullable()
                ->after('recorded_by')
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('approved_at')->nullable()->after('paid_at');

            $table->index(['original_payment_id', 'type', 'status'], 'payments_orig_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_orig_type_status_idx');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('original_payment_id');
            $table->dropColumn('approved_at');
        });
    }
};
