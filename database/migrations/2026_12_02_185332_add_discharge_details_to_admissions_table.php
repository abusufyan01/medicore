<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->string('discharge_diagnosis', 255)->nullable()->after('diagnosis_on_admission');
            $table->string('discharge_condition', 40)->nullable()->after('discharge_diagnosis'); // improved, recovered, stable, referred, lama, deceased
            $table->text('discharge_instructions')->nullable()->after('discharge_summary');
            $table->foreignId('discharged_by')->nullable()->after('admitted_by')->constrained('users')->nullOnDelete();
            $table->string('clearance_override_reason', 255)->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discharged_by');
            $table->dropColumn([
                'discharge_diagnosis',
                'discharge_condition',
                'discharge_instructions',
                'clearance_override_reason',
            ]);
        });
    }
};
