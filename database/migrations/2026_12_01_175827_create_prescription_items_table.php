<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->string('medicine_name_snapshot', 200);
            $table->string('dosage', 80); // e.g. 1 tablet, 5 ml
            $table->string('frequency', 80); // e.g. Twice daily (BD), Every 8 hours (TDS)
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedSmallInteger('quantity');
            $table->string('route', 40)->default('oral');
            $table->string('instructions', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
    }
};
