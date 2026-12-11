<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClinicalVisit;
use App\Models\PatientClinicalProfile;
use App\Support\Audit;
use App\Support\Clinical\ClinicalQueries;
use App\Support\Clinical\ClinicalValidation;
use App\Support\Clinical\VisitEditPolicy;
use App\Support\ClinicTime;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClinicalRecordController extends Controller
{
    public function index(Request $request): Response
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $this->logView('list', 'CLINICAL_PATIENT_LIST_VIEW', $request);

        return response()->view('clinical.index', [
            'rows' => ClinicalQueries::listPatients($q),
            'q' => $q,
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $this->logView($patient->id, 'CLINICAL_RECORD_VIEW', $request);

        $timezone = Settings::timezone();
        $today = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $timezone);
        $actorId = (string) $request->user()->id;

        $visits = ClinicalQueries::listVisits($patient->id);
        foreach ($visits as $visit) {
            $reason = VisitEditPolicy::lockReason(
                $actorId,
                (string) $visit->author_id,
                ClinicTime::clinicDateKey($visit->created_at, $timezone),
                $today,
            );
            $visit->setAttribute('can_edit', $reason === null);
            $visit->setAttribute('lock_reason', $reason);
        }

        $editing = null;
        $editId = (string) $request->query('edit', '');
        if ($editId !== '') {
            $editing = $visits->firstWhere('id', $editId);
            abort_if($editing === null, 404);
            abort_unless((bool) $editing->can_edit, 403, 'This clinical note is locked.');
        }

        return response()->view('clinical.show', [
            'patient' => $patient,
            'profile' => $patient->clinicalProfile,
            'visits' => $visits,
            'editing' => $editing,
            'treatmentRows' => $this->treatmentRows($editing),
            'timezone' => $timezone,
            'today' => $today,
        ]);
    }

    public function saveProfile(Request $request, string $id): RedirectResponse
    {
        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $validated = ClinicalValidation::profile([
            'medicalHistory' => (string) $request->input('medicalHistory', ''),
            'allergies' => (string) $request->input('allergies', ''),
        ]);

        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];
        $profile = $patient->clinicalProfile;
        $before = $profile === null ? null : $this->profileSnapshot($profile);

        if ($profile === null) {
            $profile = PatientClinicalProfile::create([
                'patient_id' => $patient->id,
                'medical_history' => $values['medicalHistory'],
                'allergies' => $values['allergies'],
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        } else {
            $profile->fill([
                'medical_history' => $values['medicalHistory'],
                'allergies' => $values['allergies'],
                'updated_by' => $request->user()->id,
            ])->save();
        }

        $action = $before === null ? 'CLINICAL_PROFILE_CREATED' : 'CLINICAL_PROFILE_UPDATED';
        Audit::write(
            'PatientClinicalProfile',
            $profile->id,
            $action,
            $before,
            $this->profileSnapshot($profile->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    public function storeVisit(Request $request, string $id): RedirectResponse
    {
        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $validated = ClinicalValidation::visit(
            $this->visitInput($request),
            ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone()),
        );

        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $visit = ClinicalVisit::create(array_merge($validated['values'], [
            'patient_id' => $patient->id,
            'author_id' => $request->user()->id,
        ]));

        Audit::write(
            'ClinicalVisit',
            $visit->id,
            'CLINICAL_VISIT_CREATED',
            null,
            $this->visitSnapshot($visit->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    public function updateVisit(Request $request, string $id, string $visitId): RedirectResponse
    {
        $patient = ClinicalQueries::findPatient($id);
        abort_if($patient === null, 404);

        $visit = ClinicalQueries::findVisit($visitId);
        abort_if($visit === null, 404);
        if ($visit->patient_id !== $patient->id) {
            abort(403, 'This action is not allowed for your role.');
        }

        $timezone = Settings::timezone();
        $today = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $timezone);
        $reason = VisitEditPolicy::lockReason(
            (string) $request->user()->id,
            (string) $visit->author_id,
            ClinicTime::clinicDateKey($visit->created_at, $timezone),
            $today,
        );
        if ($reason !== null) {
            abort(403, 'This clinical note is locked.');
        }

        $validated = ClinicalValidation::visit($this->visitInput($request), $today);
        if ($validated['fields'] !== []) {
            return $this->backToRecord($id)->withErrors($validated['fields'])->withInput();
        }

        $before = $this->visitSnapshot($visit);
        $visit->fill($validated['values'])->save();

        Audit::write(
            'ClinicalVisit',
            $visit->id,
            'CLINICAL_VISIT_UPDATED',
            $before,
            $this->visitSnapshot($visit->fresh()),
            $this->actor($request),
        );

        return $this->backToRecord($id);
    }

    private function visitInput(Request $request): array
    {
        $keys = [
            'visitDate', 'chiefComplaint', 'hpnYes', 'hpnDetails', 'dmYes', 'dmDetails',
            'vaUnaidedOd', 'vaUnaidedOs',
            'arOdSphere', 'arOdCylinder', 'arOdAxis', 'arOsSphere', 'arOsCylinder', 'arOsAxis',
            'lensometerOdSphere', 'lensometerOdCylinder', 'lensometerOdAxis', 'lensometerOsSphere', 'lensometerOsCylinder', 'lensometerOsAxis',
            'aidedVaOd', 'aidedVaOs', 'pdMm',
            'iopOd', 'iopOs',
            'extLidsOd', 'extLidsOs', 'extConjunctivaOd', 'extConjunctivaOs', 'extCorneaOd', 'extCorneaOs', 'extAcOd', 'extAcOs', 'extPupilOd', 'extPupilOs', 'extLensOd', 'extLensOs',
            'fundusOd', 'fundusOs',
            'assessment', 'addOd', 'addOs',
            'rxOdSphere', 'rxOdCylinder', 'rxOdAxis', 'rxOsSphere', 'rxOsCylinder', 'rxOsAxis',
            'rxDrugs', 'notes',
            'sickLeaveFrom', 'sickLeaveTo', 'sickLeaveReason',
        ];
        $input = [];
        foreach ($keys as $key) {
            $input[$key] = (string) $request->input($key, '');
        }

        $treatments = $request->input('treatments', []);
        $input['treatments'] = is_array($treatments) ? $treatments : [];

        return $input;
    }

    /**
     * Rows for the treatment-given editor: what the user just submitted when
     * validation bounced the form, else the edited visit's lines, else a
     * legacy free-text Rx split one line per drug, else one blank line.
     *
     * @return list<array<string, string>>
     */
    private function treatmentRows(?ClinicalVisit $editing): array
    {
        $blank = array_fill_keys(array_keys(ClinicalValidation::TREATMENT_FIELDS), '');

        $old = old('treatments');
        if (is_array($old) && $old !== []) {
            $rows = [];
            foreach ($old as $row) {
                $rows[] = is_array($row)
                    ? array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', array_merge($blank, array_intersect_key($row, $blank)))
                    : $blank;
            }

            return $rows === [] ? [$blank] : $rows;
        }

        if ($editing !== null && is_array($editing->treatments) && $editing->treatments !== []) {
            return array_map(
                static fn (mixed $row): array => is_array($row)
                    ? array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', array_merge($blank, array_intersect_key($row, $blank)))
                    : $blank,
                $editing->treatments,
            );
        }

        if ($editing !== null && trim((string) $editing->rx_drugs) !== '') {
            $rows = [];
            foreach (preg_split('/\r\n|\r|\n/', (string) $editing->rx_drugs) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $rows[] = array_merge($blank, ['drugName' => $line]);
                }
            }

            return $rows === [] ? [$blank] : $rows;
        }

        return [$blank];
    }

    private function profileSnapshot(PatientClinicalProfile $profile): array
    {
        return [
            'patientId' => $profile->patient_id,
            'medicalHistory' => $profile->medical_history,
            'allergies' => $profile->allergies,
        ];
    }

    private function visitSnapshot(ClinicalVisit $visit): array
    {
        return [
            'patientId' => $visit->patient_id,
            'authorId' => $visit->author_id,
            'visitDate' => $visit->visit_date?->format('Y-m-d'),
            'chiefComplaint' => $visit->chief_complaint,
            'hpnYes' => $visit->hpn_yes,
            'hpnDetails' => $visit->hpn_details,
            'dmYes' => $visit->dm_yes,
            'dmDetails' => $visit->dm_details,
            'vaUnaidedOd' => $visit->va_unaided_od,
            'vaUnaidedOs' => $visit->va_unaided_os,
            'arOdSphere' => $visit->ar_od_sphere,
            'arOdCylinder' => $visit->ar_od_cylinder,
            'arOdAxis' => $visit->ar_od_axis,
            'arOsSphere' => $visit->ar_os_sphere,
            'arOsCylinder' => $visit->ar_os_cylinder,
            'arOsAxis' => $visit->ar_os_axis,
            'lensometerOdSphere' => $visit->lensometer_od_sphere,
            'lensometerOdCylinder' => $visit->lensometer_od_cylinder,
            'lensometerOdAxis' => $visit->lensometer_od_axis,
            'lensometerOsSphere' => $visit->lensometer_os_sphere,
            'lensometerOsCylinder' => $visit->lensometer_os_cylinder,
            'lensometerOsAxis' => $visit->lensometer_os_axis,
            'aidedVaOd' => $visit->aided_va_od,
            'aidedVaOs' => $visit->aided_va_os,
            'pdMm' => $visit->pd_mm,
            'iopOd' => $visit->iop_od,
            'iopOs' => $visit->iop_os,
            'extLidsOd' => $visit->ext_lids_od,
            'extLidsOs' => $visit->ext_lids_os,
            'extConjunctivaOd' => $visit->ext_conjunctiva_od,
            'extConjunctivaOs' => $visit->ext_conjunctiva_os,
            'extCorneaOd' => $visit->ext_cornea_od,
            'extCorneaOs' => $visit->ext_cornea_os,
            'extAcOd' => $visit->ext_ac_od,
            'extAcOs' => $visit->ext_ac_os,
            'extPupilOd' => $visit->ext_pupil_od,
            'extPupilOs' => $visit->ext_pupil_os,
            'extLensOd' => $visit->ext_lens_od,
            'extLensOs' => $visit->ext_lens_os,
            'fundusOd' => $visit->fundus_od,
            'fundusOs' => $visit->fundus_os,
            'assessment' => $visit->assessment,
            'addOd' => $visit->add_od,
            'addOs' => $visit->add_os,
            'rxOdSphere' => $visit->rx_od_sphere,
            'rxOdCylinder' => $visit->rx_od_cylinder,
            'rxOdAxis' => $visit->rx_od_axis,
            'rxOsSphere' => $visit->rx_os_sphere,
            'rxOsCylinder' => $visit->rx_os_cylinder,
            'rxOsAxis' => $visit->rx_os_axis,
            'rxDrugs' => $visit->rx_drugs,
            'treatments' => $visit->treatments,
            'notes' => $visit->notes,
            'sickLeaveFrom' => $visit->sick_leave_from?->format('Y-m-d'),
            'sickLeaveTo' => $visit->sick_leave_to?->format('Y-m-d'),
            'sickLeaveReason' => $visit->sick_leave_reason,
        ];
    }

    private function actor(Request $request): array
    {
        return ['id' => (string) $request->user()->id, 'name' => (string) $request->user()->name];
    }

    private function logView(string $entityId, string $action, Request $request): void
    {
        Audit::write('ClinicalRecord', $entityId, $action, null, null, $this->actor($request));
    }

    private function backToRecord(string $patientId): RedirectResponse
    {
        return redirect("/patients/{$patientId}/clinical");
    }
}
