<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160)->index();
            $table->string('generic_name', 160)->index();
            $table->string('drug_class', 100)->nullable()->index();
            $table->string('dosage_form', 50); // tablet, capsule, syrup, injection, inhaler, drops, cream
            $table->string('strength', 60); // e.g. 500mg, 250mg/5ml
            $table->string('default_route', 40)->default('oral'); // oral, iv, im, topical, inhalation
            $table->string('default_instructions', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicines');
    }
};
