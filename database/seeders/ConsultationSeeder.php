<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Consultations\Models\Diagnosis;
use Illuminate\Database\Seeder;

class ConsultationSeeder extends Seeder
{
    public function run(): void
    {
        $diagnoses = [
            ['code' => 'I10', 'name' => 'Essential (primary) hypertension', 'category' => 'Cardiovascular'],
            ['code' => 'E11.9', 'name' => 'Type 2 diabetes mellitus without complications', 'category' => 'Endocrine'],
            ['code' => 'J06.9', 'name' => 'Acute upper respiratory infection, unspecified', 'category' => 'Respiratory'],
            ['code' => 'K21.9', 'name' => 'Gastro-esophageal reflux disease without esophagitis', 'category' => 'Gastrointestinal'],
            ['code' => 'R50.9', 'name' => 'Fever, unspecified', 'category' => 'General Symptoms'],
            ['code' => 'M54.5', 'name' => 'Low back pain', 'category' => 'Musculoskeletal'],
        ];

        foreach ($diagnoses as $diag) {
            Diagnosis::firstOrCreate(
                ['code' => $diag['code']],
                ['name' => $diag['name'], 'category' => $diag['category'], 'is_active' => true]
            );
        }
    }
}