<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\Clinical\ClinicalQueries;
use App\Support\Patients\PatientQueries;
use App\Support\Prescriptions\PrescriptionForms;
use App\Support\Roles;
use App\Support\Settings;
use App\Support\Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable prescription forms saved to a patient's record.
 *
 * - Only a doctor (STAFF role linked to a doctor staff row) using their own
 *   login can generate a form, and only when a signature is on file.
 * - The prescriber's name, qualification and registration are snapshotted
 *   from the doctor's staff record.
 * - Each form is saved as a PDF in `stored_files`, bucketed under the visit it
 *   was generated from. Reception (and the OWNER) can view and print it.
 * - Creation, view and print are audited. Forms never reach the public site,
 *   exports, SMS or campaigns.
 */
class PrescriptionFormController extends Controller
{
    /** POST /patients/{patient}/clinical/visits/{visit}/prescriptions */
    public function store(Request $request, string $patient, string $visit): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isDoctor(), 403, 'Only a doctor can prescribe.');

        $patientModel = PatientQueries::find($patient);
        abort_if($patientModel === null, 404);

        $visit = ClinicalQueries::findVisit($visit);
        abort_if($visit === null, 404);
        if ((string) $visit->patient_id !== (string) $patientModel->id) {
            abort(403, 'This visit does not belong to the patient.');
        }

        $formType = (string) $request->input('form_type', '');
        if (! in_array($formType, PrescriptionForm::types(), true)) {
            return back()->withErrors(['form_type' => 'invalid']);
        }

        $staff = $actor->staff;
        if ($staff === null || $staff->signature_url === null) {
            return back()->withErrors(['signature' => 'signatureRequired']);
        }

        $signatureKey = Storage::keyFromUrl($staff->signature_url);
        $signatureBytes = $signatureKey !== null ? Storage::get($signatureKey) : null;

        $builder = new PrescriptionForms;
        $data = $this->formData($patientModel, $visit, $staff, $formType);
        $data['signatureBytes'] = $signatureBytes;

        $pdf = $formType === PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD
            ? $builder->eyeCard($data)
            : $builder->prescriptionPaper($data);

        $pdfKey = 'prescription-form-'.(string) Str::uuid().'.pdf';
        Storage::put($pdfKey, $pdf);

        $form = PrescriptionForm::create([
            'patient_id' => $patientModel->id,
            'visit_id' => $visit->id,
            'form_type' => $formType,
            'pdf_key' => $pdfKey,
            'prescriber_user_id' => $actor->id,
            'prescriber_name' => $staff->full_name,
            'prescriber_qualification' => $staff->job_title,
            'prescriber_registration' => $staff->registration,
        ]);

        Audit::write(
            'PrescriptionForm',
            $form->id,
            'PRESCRIPTION_FORM_CREATED',
            null,
            $this->formSnapshot($form),
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return back()->with('status', __('prescription.formGenerated'));
    }

    /** GET /patients/{patient}/prescriptions/{prescription} — view / print the saved PDF. */
    public function show(Request $request, string $patient, string $prescription): Response
    {
        $actor = $request->user();
        abort_unless(Roles::canManage($actor->role) || $actor->isDoctor(), 403);

        $form = PrescriptionForm::where('id', $prescription)
            ->where('patient_id', $patient)
            ->first();
        abort_if($form === null, 404);

        $key = $form->pdf_key;
        try {
            $data = Storage::get($key);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
        if ($data === null) {
            abort(404);
        }

        $action = $request->query('print') === '1' ? 'PRESCRIPTION_FORM_PRINTED' : 'PRESCRIPTION_FORM_VIEWED';
        Audit::write(
            'PrescriptionForm',
            $form->id,
            $action,
            null,
            null,
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return response($data, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=300',
            'Content-Length' => (string) strlen($data),
            'Content-Disposition' => 'inline; filename="prescription-'.$form->form_type.'.pdf"',
        ]);
    }

    // ------------------------------------------------------------------
    // Assembly of the form payload from the visit + patient + staff record.
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function formData(Patient $patient, ClinicalVisit $visit, Staff $staff, string $formType): array
    {
        $sexLabel = match ($patient->sex) {
            'MALE' => 'Male',
            'FEMALE' => 'Female',
            'OTHER' => 'Other',
            default => '—',
        };
        $age = $patient->age === null ? '—' : (string) $patient->age;
        $visitDate = $visit->visit_date?->format('Y-m-d') ?? '';

        $common = [
            'clinicNameEn' => __t('prescription.clinicNameEn'),
            'clinicNameAm' => __t('prescription.clinicNameAm'),
            'clinicPhone' => trim((string) Settings::get('clinic_phone', '')),
            'clinicAddress' => trim((string) Settings::get('clinic_address', '')),
            'date' => $visitDate,
            'cardNo' => $patient->system_id ?? '—',
            'name' => $patient->full_name,
            'age' => $age,
            'sex' => $sexLabel,
            'prescribedBy' => $staff->full_name,
            'prescriberName' => $staff->full_name,
            'prescriberQualification' => $staff->job_title ?? '',
            'prescriberRegistration' => $staff->registration ?? '',
        ];

        if ($formType === PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD) {
            return array_merge($common, [
                'odDistantVision' => $visit->va_unaided_od ?? '',
                'odDistantSph' => $visit->rx_od_sphere ?? '',
                'odDistantCyl' => $visit->rx_od_cylinder ?? '',
                'odDistantAxis' => $visit->rx_od_axis ?? '',
                'odDistantVa' => $visit->aided_va_od ?? '',
                'osDistantVision' => $visit->va_unaided_os ?? '',
                'osDistantSph' => $visit->rx_os_sphere ?? '',
                'osDistantCyl' => $visit->rx_os_cylinder ?? '',
                'osDistantAxis' => $visit->rx_os_axis ?? '',
                'osDistantVa' => $visit->aided_va_os ?? '',
                'odCloseSph' => $visit->add_od ?? '',
                'osCloseSph' => $visit->add_os ?? '',
                'distancePd' => $visit->pd_mm ?? '',
                'nearPd' => '',
            ]);
        }

        return array_merge($common, [
            'patientName' => $patient->full_name,
            'weight' => '',
            'telNo' => $patient->phone_e164 ?? '',
            'address' => '',
            'region' => '',
            'town' => '',
            'woreda' => '',
            'kebele' => '',
            'houseNo' => '',
            'diagnosis' => $visit->assessment ?? '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formSnapshot(PrescriptionForm $form): array
    {
        return [
            'patientId' => $form->patient_id,
            'visitId' => $form->visit_id,
            'formType' => $form->form_type,
            'prescriberName' => $form->prescriber_name,
            'prescriberQualification' => $form->prescriber_qualification,
            'prescriberRegistration' => $form->prescriber_registration,
        ];
    }
}
