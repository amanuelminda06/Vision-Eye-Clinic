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
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PrescriptionFormsTest extends TestCase
{
    use CreatesPatients, CreatesUsers, RefreshDatabase;

    private function doctor(array $overrides = []): array
    {
        $staff = Staff::factory()->doctor(false)->create($overrides);
        $user = $this->createUser(['role' => Roles::STAFF, 'staff_id' => $staff->id]);

        return ['staff' => $staff, 'user' => $user];
    }

    private function visitFor(Patient $patient, array $overrides = []): ClinicalVisit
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
        ], $overrides));
    }

    /** Saved copies (doctor only, no signature needed) */
    public function test_a_doctor_generates_an_eye_prescription_card(): void
    {
        $d = $this->doctor();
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
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'prescription_paper',
            ])
            ->assertSessionHas('status')
            ->assertRedirect();

        $this->assertSame('prescription_paper', PrescriptionForm::sole()->form_type);
    }

    public function test_a_doctor_generates_a_sick_leave_certificate(): void
    {
        $d = $this->doctor();
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient, [
            'sick_leave_from' => '2026-12-10',
            'sick_leave_to' => '2026-12-12',
            'sick_leave_reason' => 'Post-operative recovery',
        ]);

        $this->actingAs($d['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}/prescriptions", [
                'form_type' => 'sick_leave',
            ])
            ->assertSessionHas('status');

        $form = PrescriptionForm::sole();
        $this->assertSame('sick_leave', $form->form_type);

        $pdf = Storage::get($form->pdf_key);
        $this->assertStringContainsString('MEDICAL CERTIFICATE', $pdf);
        // Mixed-script runs are emitted as separate text operators, so assert
        // on one contiguous word rather than the whole sentence.
        $this->assertStringContainsString('Post-operative', $pdf);
        $this->assertStringContainsString('2026-12-10', $pdf);
    }

    public function test_non_doctors_cannot_generate_saved_forms(): void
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

    /** Print on demand (everybody who can see the patient) */
    public function test_reception_can_print_all_three_forms_for_the_latest_visit(): void
    {
        $patient = $this->createPatient();
        $this->visitFor($patient, [
            'sick_leave_from' => '2026-12-10',
            'sick_leave_to' => '2026-12-14',
            'sick_leave_reason' => 'Conjunctivitis',
        ]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        foreach (['eye_prescription_card', 'prescription_paper', 'sick_leave'] as $type) {
            $this->actingAs($reception)
                ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => $type]))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }

        $this->assertSame(3, AuditLog::where('action', 'PRESCRIPTION_FORM_PRINTED')->count());
    }

    public function test_print_uses_the_visit_passed_in_the_query_string(): void
    {
        $patient = $this->createPatient(['full_name' => 'FIRST VISIT PATIENT']);
        $first = $this->visitFor($patient, ['visit_date' => '2026-01-05']);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $response = $this->actingAs($reception)
            ->get(route('prescriptions.print', [
                'patient' => $patient->id,
                'form' => 'eye_prescription_card',
                'visit' => $first->id,
            ]))
            ->assertOk();

        $this->assertStringContainsString('FIRST VISIT PATIENT', (string) $response->getContent());
    }

    public function test_the_owner_and_a_doctor_can_print_forms(): void
    {
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $owner = $this->createUser(['role' => Roles::OWNER]);
        $this->actingAs($owner)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'prescription_paper', 'visit' => $visit->id]))
            ->assertOk();

        $otherDoctor = $this->doctor();
        $this->actingAs($otherDoctor['user'])
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'sick_leave', 'visit' => $visit->id]))
            ->assertOk();
    }

    public function test_plain_staff_cannot_print_forms(): void
    {
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient);

        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $this->actingAs($plainStaff)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'eye_prescription_card', 'visit' => $visit->id]))
            ->assertForbidden();
    }

    public function test_printing_a_patient_without_a_visit_returns_404(): void
    {
        $patient = $this->createPatient();
        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'prescription_paper']))
            ->assertNotFound();
    }

    public function test_a_visit_from_another_patient_is_not_printed(): void
    {
        $patient = $this->createPatient();
        $this->visitFor($patient);

        $otherPatient = $this->createPatient();
        $otherVisit = $this->visitFor($otherPatient);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $this->actingAs($reception)
            ->get(route('prescriptions.print', [
                'patient' => $patient->id,
                'form' => 'prescription_paper',
                'visit' => $otherVisit->id,
            ]))
            ->assertNotFound();
    }

    /** View / print saved PDFs */
    public function test_reception_can_view_and_print_a_saved_form(): void
    {
        $d = $this->doctor();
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

    /** Treatment lines print on the prescription paper, one row per line. */
    public function test_treatment_lines_print_on_their_own_prescription_rows(): void
    {
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient, [
            'treatments' => [
                [
                    'drugName' => 'Timolol',
                    'strength' => '0.5%',
                    'dosageForm' => 'eye drops',
                    'dose' => '1 drop twice daily',
                    'duration' => '4 weeks',
                    'quantity' => '1 bottle',
                ],
                [
                    'drugName' => 'Amoxicillin',
                    'strength' => '250mg',
                    'dosageForm' => 'capsule',
                    'dose' => '1 capsule three times daily',
                    'duration' => '5 days',
                    'quantity' => '15',
                ],
            ],
        ]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $response = $this->actingAs($reception)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'prescription_paper', 'visit' => $visit->id]))
            ->assertOk();

        $pdf = (string) $response->getContent();
        $lines = $this->pdfTextLines($pdf);
        $printed = implode("\n", $lines);
        $this->assertStringContainsString('Treatment given', $printed);
        $this->assertStringContainsString('Timolol 0.5% (eye drops)', $printed);
        $this->assertStringContainsString('1 drop twice daily', $printed);
        $this->assertStringContainsString('4 weeks', $printed);
        $this->assertStringContainsString('Qty 1 bottle', $printed);
        $this->assertStringContainsString('Amoxicillin 250mg (capsule)', $printed);
        $this->assertStringContainsString('1 capsule three times daily', $printed);
        $this->assertStringContainsString('Qty 15', $printed);

        // Each treatment sits on its own row: same column, different heights.
        $positions = [];
        foreach (['Timolol', 'Amoxicillin'] as $drug) {
            $at = strpos($pdf, $drug);
            $this->assertNotFalse($at, "Drug {$drug} not printed");
            preg_match_all('/1 0 0 1 ([\d.]+) ([\d.]+) Tm/', substr($pdf, 0, $at), $matches);
            $this->assertNotEmpty($matches[1]);
            $positions[] = [(float) end($matches[1]), (float) end($matches[2])];
        }
        $this->assertEqualsWithDelta($positions[0][0], $positions[1][0], 0.01);
        $this->assertNotSame($positions[0][1], $positions[1][1]);
    }

    /**
     * Rebuild printed text lines from the PDF content stream: mixed-script
     * writing emits one operator per word, so lines are regrouped by their
     * baseline (y) and ordered by x.
     *
     * @return list<string>
     */
    private function pdfTextLines(string $pdf): array
    {
        preg_match_all("/1 0 0 1 ([\\d.]+) ([\\d.]+) Tm \\(((?:\\\\.|[^()\\\\])*)\) Tj/", $pdf, $matches, PREG_SET_ORDER);

        $byBaseline = [];
        foreach ($matches as $match) {
            $text = stripcslashes($match[3]);
            if (trim($text) === '') {
                continue;
            }
            $byBaseline[$match[2]][] = [(float) $match[1], $text];
        }

        $lines = [];
        foreach ($byBaseline as $ops) {
            usort($ops, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $lines[] = trim((string) preg_replace('/\s+/', ' ', implode(' ', array_column($ops, 1))));
        }

        return $lines;
    }

    public function test_legacy_rx_drugs_print_as_prescription_rows(): void
    {
        $patient = $this->createPatient();
        $visit = $this->visitFor($patient, [
            'rx_drugs' => "Legacy Drug One\nLegacy Drug Two",
        ]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $response = $this->actingAs($reception)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'prescription_paper', 'visit' => $visit->id]))
            ->assertOk();

        $printed = implode("\n", $this->pdfTextLines((string) $response->getContent()));
        $this->assertStringContainsString('Legacy Drug One', $printed);
        $this->assertStringContainsString('Legacy Drug Two', $printed);
    }

    public function test_many_treatment_lines_still_fit_the_prescription_paper(): void
    {
        $treatments = [];
        for ($i = 1; $i <= 15; $i++) {
            $treatments[] = [
                'drugName' => 'Drug'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'strength' => '10mg',
                'dosageForm' => 'tablet',
                'dose' => '1 tablet daily',
                'duration' => '7 days',
                'quantity' => '7',
            ];
        }

        $patient = $this->createPatient();
        $visit = $this->visitFor($patient, ['treatments' => $treatments]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $response = $this->actingAs($reception)
            ->get(route('prescriptions.print', ['patient' => $patient->id, 'form' => 'prescription_paper', 'visit' => $visit->id]))
            ->assertOk();

        $pdf = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('Drug01', $pdf);
        $this->assertStringContainsString('Drug15', $pdf);
        $this->assertStringContainsString('TOTAL', $pdf);
    }

    /** The generated PDF is a real document containing the form fields. */
    public function test_the_generated_pdf_is_valid_and_labeled(): void
    {
        $d = $this->doctor();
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
