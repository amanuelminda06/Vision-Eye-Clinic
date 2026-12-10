<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Support\Roles;
use App\Support\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PrescriptionFormsTest extends TestCase
{
    use CreatesPatients, CreatesUsers, RefreshDatabase;

    private const SIG_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function sigBytes(): string
    {
        return base64_decode(self::SIG_PNG);
    }

    private function doctor(array $overrides = []): array
    {
        $staff = Staff::factory()->doctor(false)->create($overrides);
        $user = $this->createUser(['role' => Roles::STAFF, 'staff_id' => $staff->id]);

        return ['staff' => $staff, 'user' => $user];
    }

    private function storeSignature(Staff $staff, ?string $contents = null): string
    {
        $contents ??= $this->sigBytes();
        $key = 'doctor-signature-test.png';
        Storage::put($key, $contents);
        $staff->forceFill(['signature_url' => '/uploads/'.$key])->save();

        return $key;
    }

    private function uploadSignature(string $filename = 'sign.png', int $size = 10): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $this->sigBytes().str_repeat("\x00", max(0, $size - strlen($this->sigBytes()))));
    }

    private function visitFor(Patient $patient, array $rx = []): ClinicalVisit
    {
        return ClinicalVisit::create(array_merge([
            'patient_id' => $patient->id,
            'author_id' => $this->createUser(['role' => Roles::OWNER])->id,
            'visit_date' => '2026-12-10',
            'chief_complaint' => 'Blurred vision',
            'va_unaided_od' => '6/12',
            'va_unaided_os' => '6/9',
            'rx_od_sphere' => '-1.00',
            'rx_od_cylinder' => '-0.50',
            'rx_od_axis' => '180',
            'aided_va_od' => '6/6',
            'rx_os_sphere' => '-1.25',
            'rx_os_cylinder' => '-0.75',
            'rx_os_axis' => '170',
            'aided_va_os' => '6/6',
            'add_od' => '+1.50',
            'add_os' => '+1.50',
            'pd_mm' => '62',
            'assessment' => 'Refractive error',
        ], $rx));
    }

    /** POST /staff/{id}/signature */
    public function test_doctor_can_upload_their_own_signature(): void
    {
        $d = $this->doctor();

        $this->actingAs($d['user'])
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => $this->uploadSignature('sign.png', 10),
            ])
            ->assertSessionHas('status')
            ->assertRedirect();

        $this->assertNotNull($d['staff']->fresh()->signature_url);
        $this->assertSame('DOCTOR_SIGNATURE_UPLOADED', AuditLog::where('action', 'DOCTOR_SIGNATURE_UPLOADED')->sole()->action);
    }

    public function test_doctor_can_replace_their_own_signature(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $oldKey = Storage::keyFromUrl($d['staff']->fresh()->signature_url);

        $this->actingAs($d['user'])
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => $this->uploadSignature('sign2.png', 10),
            ])
            ->assertRedirect();

        $this->assertNotSame($oldKey, Storage::keyFromUrl($d['staff']->fresh()->signature_url));
        $this->assertFalse(Storage::exists($oldKey));
        $this->assertSame('DOCTOR_SIGNATURE_REPLACED', AuditLog::where('action', 'DOCTOR_SIGNATURE_REPLACED')->sole()->action);
    }

    public function test_only_the_doctor_can_upload_a_signature(): void
    {
        $d = $this->doctor();
        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => $this->uploadSignature('sign.png', 10),
            ])
            ->assertForbidden();

        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $this->actingAs($plainStaff)
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => $this->uploadSignature('sign.png', 10),
            ])
            ->assertForbidden();
    }

    public function test_a_doctor_cannot_upload_another_doctors_signature(): void
    {
        $d = $this->doctor();
        $other = $this->doctor();

        $this->actingAs($d['user'])
            ->post('/staff/'.$other['staff']->id.'/signature', [
                'signature' => $this->uploadSignature('sign.png', 10),
            ])
            ->assertForbidden();
    }

    public function test_signature_must_be_png_or_jpg_and_under_one_megabyte(): void
    {
        $d = $this->doctor();

        $this->actingAs($d['user'])
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => UploadedFile::fake()->createWithContent('sign.txt', str_repeat('a', 10)),
            ])
            ->assertSessionHasErrors('signature');

        $this->actingAs($d['user'])
            ->post('/staff/'.$d['staff']->id.'/signature', [
                'signature' => UploadedFile::fake()->createWithContent('big.png', $this->sigBytes().str_repeat("\x00", 1024 * 1024 + 1)),
            ])
            ->assertSessionHasErrors('signature');
    }

    /** GET /staff/{id}/signature */
    public function test_the_owner_can_view_a_doctor_signature(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->get('/staff/'.$d['staff']->id.'/signature')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_the_doctor_can_view_their_own_signature(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);

        $this->actingAs($d['user'])
            ->get('/staff/'.$d['staff']->id.'/signature')
            ->assertOk();
    }

    public function test_no_signature_returns_404(): void
    {
        $d = $this->doctor();
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->get('/staff/'.$d['staff']->id.'/signature')
            ->assertNotFound();
    }

    /** Prescription form generation */
    public function test_a_doctor_generates_an_eye_prescription_card(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk();

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ])
            ->assertSessionHas('status')
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $form = PrescriptionForm::sole();
        $this->assertSame('eye_prescription_card', $form->form_type);
        $this->assertSame($patient->id, $form->patient_id);
        $this->assertSame($visit->id, $form->visit_id);
        $this->assertSame($d['staff']->full_name, $form->prescriber_name);
        $this->assertSame($d['staff']->job_title, $form->prescriber_qualification);
        $this->assertNotNull($form->pdf_key);
        $this->assertTrue(Storage::exists($form->pdf_key));

        $this->assertSame('PRESCRIPTION_FORM_CREATED', AuditLog::where('action', 'PRESCRIPTION_FORM_CREATED')->sole()->action);
    }

    public function test_a_doctor_generates_a_prescription_paper(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk();

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'prescription_paper',
            ])
            ->assertSessionHas('status')
            ->assertRedirect();

        $this->assertSame('prescription_paper', PrescriptionForm::sole()->form_type);
    }

    public function test_non_doctors_cannot_generate_forms(): void
    {
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $this->actingAs($reception)
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ])
            ->assertForbidden();

        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $this->actingAs($plainStaff)
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ])
            ->assertForbidden();
    }

    public function test_a_form_cannot_be_generated_without_a_signature_on_file(): void
    {
        $d = $this->doctor(); // no signature uploaded
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ])
            ->assertSessionHasErrors('signature');

        $this->assertSame(0, PrescriptionForm::count());
    }

    /** View / print the saved PDF */
    public function test_reception_can_view_and_print_a_saved_form(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'prescription_paper',
            ]);

        $form = PrescriptionForm::sole();
        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($reception)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]).'?print=1')
            ->assertOk();

        $this->assertSame(1, AuditLog::where('action', 'PRESCRIPTION_FORM_VIEWED')->count());
        $this->assertSame(1, AuditLog::where('action', 'PRESCRIPTION_FORM_PRINTED')->count());
    }

    public function test_the_owner_and_any_doctor_can_view_a_saved_form(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ]);
        $form = PrescriptionForm::sole();

        $owner = $this->createUser(['role' => Roles::OWNER]);
        $otherDoctor = $this->doctor();

        $this->actingAs($owner)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertOk();
        $this->actingAs($otherDoctor['user'])
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertOk();
    }

    public function test_plain_staff_cannot_view_a_saved_form(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ]);
        $form = PrescriptionForm::sole();

        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $this->actingAs($plainStaff)
            ->get(route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]))
            ->assertForbidden();
    }

    public function test_wrong_patient_id_returns_404(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ]);
        $form = PrescriptionForm::sole();

        $otherPatient = $this->createPatient();
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->get(route('prescriptions.show', ['patient' => $otherPatient->id, 'prescription' => $form->id]))
            ->assertNotFound();
    }

    /** The generated PDF is a real document containing the form fields. */
    public function test_the_generated_pdf_is_valid_and_labeled(): void
    {
        $d = $this->doctor();
        $this->storeSignature($d['staff']);
        $patient = $this->createPatient(['full_name' => 'TEST PATIENT']);
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'eye_prescription_card',
            ]);

        $pdf = Storage::get(PrescriptionForm::sole()->pdf_key);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('VISION OPTOMETRY MEDIUM EYE CLINIC', $pdf);
        $this->assertStringContainsString('TEST PATIENT', $pdf);
        $this->assertStringContainsString('RIGHT EYE', $pdf);
        $this->assertStringContainsString('DISTANT', $pdf);
    }
}
