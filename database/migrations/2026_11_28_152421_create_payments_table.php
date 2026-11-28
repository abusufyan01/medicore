<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_number', 30)->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 100);
            $table->string('type', 20)->default('payment'); // payment, refund
            $table->decimal('amount', 12, 2);
            $table->string('method', 30); // cash, card, bank, cheque
            $table->string('reference', 120)->nullable();
            $table->string('status', 30)->default('completed')->index(); // completed, voided
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamps();

            $table->unique(['invoice_id', 'idempotency_key'], 'payments_invoice_idempotency_unique');
            $table->index(['invoice_id', 'status']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_positive_amount CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
