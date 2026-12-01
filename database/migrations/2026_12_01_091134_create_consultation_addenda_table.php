<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_addenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained('consultations')->restrictOnDelete();
            $table->foreignId('authored_by')->constrained('users')->restrictOnDelete();
            $table->text('content');
            $table->timestamp('authored_at')->useCurrent();
            $table->timestamps();

            $table->index(['consultation_id', 'authored_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_addenda');
    }
};
