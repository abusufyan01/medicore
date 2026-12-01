<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('diagnosis_id')->constrained('diagnoses')->restrictOnDelete();
            $table->string('type', 20)->default('primary'); // primary, secondary, differential
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['consultation_id', 'diagnosis_id'], 'consultation_diagnoses_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_diagnoses');
    }
};
