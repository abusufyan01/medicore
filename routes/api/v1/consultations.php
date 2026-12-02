<?php

declare(strict_types=1);

use App\Modules\Consultations\Http\Controllers\ConsultationController;
use App\Modules\Consultations\Http\Controllers\DiagnosisController;
use App\Modules\Consultations\Http\Controllers\MedicalRecordController;
use App\Modules\Consultations\Http\Controllers\MedicineController;
use App\Modules\Consultations\Http\Controllers\PatientTimelineController;
use App\Modules\Consultations\Http\Controllers\PrescriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {

    // Diagnoses
    Route::get('/diagnoses', [DiagnosisController::class, 'index'])
        ->middleware('permission:consultations.view')
        ->name('v1.diagnoses.index');

    // Consultations
    Route::prefix('consultations')->group(function (): void {

        Route::get('/', [ConsultationController::class, 'index'])
            ->middleware('permission:consultations.view')
            ->name('v1.consultations.index');

        Route::post('/', [ConsultationController::class, 'store'])
            ->middleware('permission:consultations.create')
            ->name('v1.consultations.store');

        Route::get('/{consultation}', [ConsultationController::class, 'show'])
            ->middleware('permission:consultations.view')
            ->name('v1.consultations.show');

        Route::patch('/{consultation}', [ConsultationController::class, 'update'])
            ->middleware('permission:consultations.update')
            ->name('v1.consultations.update');

        Route::post('/{consultation}/complete', [ConsultationController::class, 'complete'])
            ->middleware('permission:consultations.complete')
            ->name('v1.consultations.complete');

        Route::post('/{consultation}/addenda', [ConsultationController::class, 'storeAddendum'])
            ->middleware('permission:consultations.update')
            ->name('v1.consultations.addenda.store');
    });

    // Medicines
    Route::prefix('medicines')->group(function (): void {

        Route::get('/', [MedicineController::class, 'index'])
            ->middleware('permission:medicines.view')
            ->name('v1.medicines.index');

        Route::post('/', [MedicineController::class, 'store'])
            ->middleware('permission:medicines.manage')
            ->name('v1.medicines.store');

        Route::get('/{medicine}', [MedicineController::class, 'show'])
            ->middleware('permission:medicines.view')
            ->name('v1.medicines.show');

        Route::patch('/{medicine}', [MedicineController::class, 'update'])
            ->middleware('permission:medicines.manage')
            ->name('v1.medicines.update');

        Route::delete('/{medicine}', [MedicineController::class, 'destroy'])
            ->middleware('permission:medicines.manage')
            ->name('v1.medicines.destroy');
    });

    // Prescriptions
    Route::prefix('prescriptions')->group(function (): void {

        Route::get('/', [PrescriptionController::class, 'index'])
            ->middleware('permission:prescriptions.view')
            ->name('v1.prescriptions.index');

        Route::post('/', [PrescriptionController::class, 'store'])
            ->middleware('permission:prescriptions.create')
            ->name('v1.prescriptions.store');

        Route::get('/{prescription}', [PrescriptionController::class, 'show'])
            ->middleware('permission:prescriptions.view')
            ->name('v1.prescriptions.show');

        Route::post('/{prescription}/cancel', [PrescriptionController::class, 'cancel'])
            ->middleware('permission:prescriptions.cancel')
            ->name('v1.prescriptions.cancel');

        Route::get('/{prescription}/pdf', [PrescriptionController::class, 'pdf'])
            ->middleware('permission:prescriptions.view')
            ->name('v1.prescriptions.pdf');
    });

    // medical-records

    Route::prefix('medical-records')->group(function (): void {
        Route::get('/', [MedicalRecordController::class, 'index'])
            ->middleware('permission:medical_records.view')
            ->name('v1.medical-records.index');

        Route::post('/', [MedicalRecordController::class, 'store'])
            ->middleware('permission:medical_records.create')
            ->name('v1.medical-records.store');

        Route::get('/{medicalRecord}', [MedicalRecordController::class, 'show'])
            ->middleware('permission:medical_records.view')
            ->name('v1.medical-records.show');

        Route::patch('/{medicalRecord}', [MedicalRecordController::class, 'update'])
            ->middleware('permission:medical_records.update')
            ->name('v1.medical-records.update');

        Route::post('/{medicalRecord}/attachments', [MedicalRecordController::class, 'storeAttachment'])
            ->middleware('permission:medical_records.update')
            ->name('v1.medical-records.attachments.store');

        Route::get('/{medicalRecord}/attachments/{attachment}/download', [MedicalRecordController::class, 'downloadAttachment'])
            ->middleware('permission:medical_records.view')
            ->name('v1.medical-records.attachments.download');
    });

    Route::get('/patients/{patient}/timeline', [PatientTimelineController::class, 'index'])
        ->middleware('permission:patients.view')
        ->name('v1.patients.timeline');
});
