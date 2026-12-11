<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\Staff;
use App\Support\Audit;
use App\Support\Clinical\ClinicalQueries;
use App\Support\Clinical\ClinicalValidation;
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
 * The three printable patient forms: eye prescription card, prescription
 * paper and sick-leave medical certificate.
 *
 * - Anyone who may see the patient (OWNER, RECEPTION) or the clinical record
 *   (doctors) can print all three on demand from the patient/clinical pages.
 * - A doctor can additionally save a PDF copy under the visit; the prescriber
 *   name, qualification and registration are snapshotted from their staff
 *   record.
 * - Signature lines print blank — the doctor or the owner signs by hand.
 * - Printing, viewing and saving are audited. Forms never reach the public
 *   site, exports, SMS or campaigns.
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

        $visitModel = ClinicalQueries::findVisit($visit);
        abort_if($visitModel === null, 404);
        if ((string) $visitModel->patient_id !== (string) $patientModel->id) {
            abort(403, 'This visit does not belong to the patient.');
        }

        $formType = (string) $request->input('form_type', '');
        if (! in_array($formType, PrescriptionForm::types(), true)) {
            return back()->withErrors(['form_type' => 'invalid']);
        }

        $staff = $actor->staff;
        abort_if($staff === null, 403, 'Only a doctor can prescribe.');

        $pdf = $this->render($patientModel, $visitModel, $staff, $formType);

        $pdfKey = 'prescription-form-'.(string) Str::uuid().'.pdf';
        Storage::put($pdfKey, $pdf);

        $form = PrescriptionForm::create([
            'patient_id' => $patientModel->id,
            'visit_id' => $visitModel->id,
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

    /**
     * GET /patients/{patient}/forms/{form} — render any of the three forms on
     * demand and open it for printing. `?visit=` picks a visit; the latest
     * visit is used by default.
     */
    public function print(Request $request, string $patient, string $formType): Response
    {
        $actor = $request->user();
        abort_unless(Roles::canManage($actor->role) || $actor->isDoctor(), 403, 'This action is not allowed for your role.');

        if (! in_array($formType, PrescriptionForm::types(), true)) {
            abort(404);
        }

        $patientModel = PatientQueries::find($patient);
        abort_if($patientModel === null, 404);

        $visitId = (string) $request->query('visit', '');
        $visit = $visitId !== ''
            ? ClinicalQueries::findVisit($visitId)
            : ClinicalVisit::with(['author.staff'])
                ->where('patient_id', $patientModel->id)
                ->orderByDesc('visit_date')
                ->orderByDesc('created_at')
                ->first();

        if ($visit === null || (string) $visit->patient_id !== (string) $patientModel->id) {
            abort(404);
        }

        $pdf = $this->render($patientModel, $visit, $visit->author?->staff, $formType);

        Audit::write(
            'PrescriptionForm',
            (string) $visit->id,
            'PRESCRIPTION_FORM_PRINTED',
            null,
            ['formType' => $formType, 'visitId' => (string) $visit->id],
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($pdf),
            'Content-Disposition' => 'inline; filename="'.$this->filename($formType).'"',
        ]);
    }

    /** GET /patients/{patient}/prescriptions/{prescription} — view / print a saved PDF. */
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
            'Content-Disposition' => 'inline; filename="'.$this->filename($form->form_type).'"',
        ]);
    }

    // ------------------------------------------------------------------
    // Assembly of the form payload from the visit + patient + staff record.
    // ------------------------------------------------------------------

    private function render(Patient $patient, ClinicalVisit $visit, ?Staff $staff, string $formType): string
    {
        $builder = new PrescriptionForms;

        return match ($formType) {
            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => $builder->eyeCard($this->formData($patient, $visit, $staff, $formType)),
            PrescriptionForm::TYPE_SICK_LEAVE => $builder->sickLeave($this->formData($patient, $visit, $staff, $formType)),
            default => $builder->prescriptionPaper($this->formData($patient, $visit, $staff, $formType)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Patient $patient, ClinicalVisit $visit, ?Staff $staff, string $formType): array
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
            'prescribedBy' => $staff?->full_name ?? '',
            'prescriberName' => $staff?->full_name ?? '',
            'prescriberQualification' => $staff?->job_title ?? '',
            'prescriberRegistration' => $staff?->registration ?? '',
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

        if ($formType === PrescriptionForm::TYPE_SICK_LEAVE) {
            $from = $visit->sick_leave_from;
            $to = $visit->sick_leave_to;
            $days = ($from !== null && $to !== null && $to->greaterThanOrEqualTo($from))
                ? (string) ((int) $from->diffInDays($to) + 1)
                : '';

            return array_merge($common, [
                'patientName' => $patient->full_name,
                'diagnosis' => $visit->assessment ?? '',
                'sickLeaveFrom' => $from?->format('Y-m-d') ?? '',
                'sickLeaveTo' => $to?->format('Y-m-d') ?? '',
                'sickLeaveDays' => $days,
                'sickLeaveReason' => $visit->sick_leave_reason ?? '',
                'resumeDate' => $to !== null ? $to->copy()->addDay()->format('Y-m-d') : '',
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
            'treatments' => $this->treatmentLines($visit),
        ]);
    }

    /**
     * The visit's treatment lines for the prescription paper, one entry per
     * printed row. Visits recorded before structured lines existed fall back
     * to their free-text Rx drugs, split one line per entry.
     *
     * @return list<array<string, string>>
     */
    private function treatmentLines(ClinicalVisit $visit): array
    {
        $blank = array_fill_keys(array_keys(ClinicalValidation::TREATMENT_FIELDS), '');

        if (is_array($visit->treatments) && $visit->treatments !== []) {
            $lines = [];
            foreach ($visit->treatments as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $line = array_map(
                    static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
                    array_merge($blank, array_intersect_key($row, $blank)),
                );
                if (implode('', $line) !== '') {
                    $lines[] = $line;
                }
            }

            if ($lines !== []) {
                return $lines;
            }
        }

        if (trim((string) $visit->rx_drugs) !== '') {
            $lines = [];
            foreach (preg_split('/\r\n|\r|\n|;/u', (string) $visit->rx_drugs) ?: [] as $entry) {
                $entry = trim($entry);
                if ($entry !== '') {
                    $lines[] = array_merge($blank, ['drugName' => $entry]);
                }
            }

            return $lines;
        }

        return [];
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

    private function filename(string $formType): string
    {
        return match ($formType) {
            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => 'eye-prescription-card.pdf',
            PrescriptionForm::TYPE_SICK_LEAVE => 'sick-leave-certificate.pdf',
            default => 'prescription-paper.pdf',
        };
    }
}
