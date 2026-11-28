<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payment_intents', function (Blueprint $table) {
            $table->id();
            $table->string('intent_reference', 40)->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('initiated_by')->constrained('users')->restrictOnDelete();
            $table->string('gateway', 40)->index();
            $table->string('gateway_reference', 120)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('PKR');
            $table->string('status', 30)->default('pending')->index(); // pending, succeeded, failed
            $table->string('checkout_url', 500);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_reference'], 'online_intents_gateway_ref_unique');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway', 40)->nullable()->after('method');
            $table->unique(['gateway', 'reference'], 'payments_gateway_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_gateway_reference_unique');
            $table->dropColumn('gateway');
        });

        Schema::dropIfExists('online_payment_intents');
    }
};
