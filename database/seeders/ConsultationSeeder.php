<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Consultations\Models\Diagnosis;
use App\Modules\Consultations\Models\Medicine;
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

        $medView = Permission::firstOrCreate(['name' => 'medicines.view'], ['group' => 'consultations']);
        $medManage = Permission::firstOrCreate(['name' => 'medicines.manage'], ['group' => 'consultations']);
        $rxView = Permission::firstOrCreate(['name' => 'prescriptions.view'], ['group' => 'consultations']);
        $rxCreate = Permission::firstOrCreate(['name' => 'prescriptions.create'], ['group' => 'consultations']);
        $rxCancel = Permission::firstOrCreate(['name' => 'prescriptions.cancel'], ['group' => 'consultations']);

        $adminRole = Role::where('name', 'admin')->first();
        $adminRole?->permissions()->syncWithoutDetaching([$medView->id, $medManage->id, $rxView->id, $rxCreate->id, $rxCancel->id]);

        $doctorRole = Role::where('name', 'doctor')->first();
        $doctorRole?->permissions()->syncWithoutDetaching([$medView->id, $rxView->id, $rxCreate->id, $rxCancel->id]);

        $patientRole = Role::where('name', 'patient')->first();
        $patientRole?->permissions()->syncWithoutDetaching([$medView->id, $rxView->id]);

        $pharmacistRole = Role::where('name', 'pharmacist')->first();
        $pharmacistRole?->permissions()->syncWithoutDetaching([$medView->id, $rxView->id]);

        $medicines = [
            ['code' => 'MED-AMOX-500', 'name' => 'Amoxil 500mg', 'generic_name' => 'Amoxicillin', 'drug_class' => 'Penicillin', 'dosage_form' => 'capsule', 'strength' => '500mg', 'default_route' => 'oral', 'default_instructions' => 'Take 1 capsule every 8 hours after meals'],
            ['code' => 'MED-PARA-500', 'name' => 'Panadol 500mg', 'generic_name' => 'Paracetamol', 'drug_class' => 'Analgesic', 'dosage_form' => 'tablet', 'strength' => '500mg', 'default_route' => 'oral', 'default_instructions' => 'Take 1-2 tablets every 6 hours as needed for fever/pain'],
            ['code' => 'MED-AMLO-5', 'name' => 'Norvasc 5mg', 'generic_name' => 'Amlodipine', 'drug_class' => 'Calcium Channel Blocker', 'dosage_form' => 'tablet', 'strength' => '5mg', 'default_route' => 'oral', 'default_instructions' => 'Take 1 tablet once daily in the morning'],
            ['code' => 'MED-OMEP-20', 'name' => 'Risek 20mg', 'generic_name' => 'Omeprazole', 'drug_class' => 'Proton Pump Inhibitor', 'dosage_form' => 'capsule', 'strength' => '20mg', 'default_route' => 'oral', 'default_instructions' => 'Take 1 capsule 30 minutes before breakfast'],
        ];

        foreach ($medicines as $med) {
            Medicine::firstOrCreate(
                ['code' => $med['code']],
                array_merge($med, ['is_active' => true])
            );
        }

        $mrView = Permission::where('name', 'medical_records.view')->firstOrFail();
        $mrCreate = Permission::where('name', 'medical_records.create')->firstOrFail();
        $mrUpdate = Permission::where('name', 'medical_records.update')->firstOrFail();

        $adminRole?->permissions()->syncWithoutDetaching([$mrView->id]);
        $doctorRole?->permissions()->syncWithoutDetaching([$mrView->id, $mrCreate->id, $mrUpdate->id]);
        $patientRole?->permissions()->syncWithoutDetaching([$mrView->id]);
    }
}
