@extends('layouts.app')

@section('title', __('clinical.recordTitle'))

@php
    use App\Support\ClinicTime;
    use App\Support\Clinical\VisitEditPolicy;

    $sexLabel = match ($patient->sex) {
        'MALE' => __('patients.sexMale'),
        'FEMALE' => __('patients.sexFemale'),
        'OTHER' => __('patients.sexOther'),
        default => '—',
    };

    $visitDateValue = old('visitDate', $editing?->visit_date?->format('Y-m-d') ?? $today);
@endphp

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.recordTitle') }}</p>
                <h1 class="text-xl font-semibold text-slate-900">{{ $patient->full_name }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ __('patients.systemId') }}: <span class="font-mono">{{ $patient->system_id ?? '—' }}</span>
                    · {{ $sexLabel }}
                    · {{ patient_age_label($patient->age, $patient->age_months) }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('clinical.index') }}" class="btn-secondary">{{ __('clinical.backToPatients') }}</a>
            </div>
        </div>

        @include('clinical.partials.allergy-banner', ['allergies' => $profile?->allergies])

        {{-- Medical history + allergies (profile) --}}
        <form method="POST" action="{{ route('clinical.profile.save', $patient->id) }}" class="card space-y-4 p-5">
            @csrf
            <div>
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.historyTitle') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.historyHint') }}</p>
            </div>
            <div>
                <label class="label" for="clinical-history">{{ __('clinical.medicalHistory') }}</label>
                <textarea class="input-field min-h-24" id="clinical-history" name="medicalHistory" rows="5" maxlength="5000">{{ old('medicalHistory', $profile?->medical_history ?? '') }}</textarea>
                @error('medicalHistory')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>
            <div>
                <label class="label" for="clinical-allergies">{{ __('clinical.allergies') }}</label>
                <textarea class="input-field min-h-16" id="clinical-allergies" name="allergies" rows="3" maxlength="2000">{{ old('allergies', $profile?->allergies ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.allergiesHint') }}</p>
                @error('allergies')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>
            <button type="submit" class="btn-primary">{{ __('clinical.saveProfile') }}</button>
        </form>

        {{-- New / edit visit form --}}
        <div id="visit-form" class="card space-y-4 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-800">{{ $editing ? __('clinical.visitEdit') : __('clinical.visitNew') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('clinical.sameDayHint') }}</p>
                </div>
                @if ($editing)
                    <a href="{{ route('clinical.show', $patient->id) }}" class="btn-secondary text-xs">{{ __('common.cancel') }}</a>
                @endif
            </div>

            <form method="POST"
                  action="{{ $editing ? route('clinical.visits.update', [$patient->id, $editing->id]) : route('clinical.visits.store', $patient->id) }}"
                  class="space-y-6">
                @csrf

                {{-- 1. VISIT DATE --}}
                <div class="max-w-xs">
                    <label class="label" for="visit-date">VISIT DATE <span class="text-slate-400 font-normal">(DD/MM/YYYY)</span></label>
                    <input class="input-field" id="visit-date" name="visitDate" type="date" max="{{ $today }}" value="{{ $visitDateValue }}">
                    @error('visitDate')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                {{-- 2. HISTORY --}}
                <div class="space-y-3">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">HISTORY</h3>
                    <div>
                        <label class="label" for="visit-complaint">Chief complaint (C/C)</label>
                        <textarea class="input-field min-h-16" id="visit-complaint" name="chiefComplaint" rows="2" maxlength="2000">{{ old('chiefComplaint', $editing?->chief_complaint ?? '') }}</textarea>
                        @error('chiefComplaint')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="hpn-yes">Hx of HPN (yes/no)</label>
                            <select class="input-field" id="hpn-yes" name="hpnYes">
                                <option value="">—</option>
                                <option value="yes" @selected(old('hpnYes', $editing?->hpn_yes === true ? 'yes' : ($editing?->hpn_yes === false ? 'no' : '')) === 'yes')>yes</option>
                                <option value="no" @selected(old('hpnYes', $editing?->hpn_yes === true ? 'yes' : ($editing?->hpn_yes === false ? 'no' : '')) === 'no')>no</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="hpn-details">If yes, details</label>
                            <input class="input-field w-full" id="hpn-details" name="hpnDetails" type="text" maxlength="2000" value="{{ old('hpnDetails', $editing?->hpn_details ?? '') }}">
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="dm-yes">Hx of DM (yes/no)</label>
                            <select class="input-field" id="dm-yes" name="dmYes">
                                <option value="">—</option>
                                <option value="yes" @selected(old('dmYes', $editing?->dm_yes === true ? 'yes' : ($editing?->dm_yes === false ? 'no' : '')) === 'yes')>yes</option>
                                <option value="no" @selected(old('dmYes', $editing?->dm_yes === true ? 'yes' : ($editing?->dm_yes === false ? 'no' : '')) === 'no')>no</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="dm-details">If yes, details</label>
                            <input class="input-field w-full" id="dm-details" name="dmDetails" type="text" maxlength="2000" value="{{ old('dmDetails', $editing?->dm_details ?? '') }}">
                        </div>
                    </div>
                </div>

                {{-- 3. VISUAL ACUITY --}}
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">VISUAL ACUITY</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="va-unaided-od">VA, unaided (VOD)</label>
                            <input class="input-field w-full" id="va-unaided-od" name="vaUnaidedOd" type="text" maxlength="32" value="{{ old('vaUnaidedOd', $editing?->va_unaided_od ?? '') }}">
                        </div>
                        <div>
                            <label class="label" for="va-unaided-os">VA, unaided (VOS)</label>
                            <input class="input-field w-full" id="va-unaided-os" name="vaUnaidedOs" type="text" maxlength="32" value="{{ old('vaUnaidedOs', $editing?->va_unaided_os ?? '') }}">
                        </div>
                    </div>
                </div>

                {{-- 4. REFRACTION --}}
                <div class="space-y-3">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">REFRACTION</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-2">
                            <p class="text-xs font-medium text-slate-600">RIGHT EYE (OD)</p>
                        </div>
                        <div class="space-y-2">
                            <p class="text-xs font-medium text-slate-600">LEFT EYE (OS)</p>
                        </div>
                    </div>
                    {{-- AR --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="label">AR, auto-refraction (OD)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="arOdSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('arOdSphere', $editing?->ar_od_sphere ?? '') }}">
                                <input class="input-field" name="arOdCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('arOdCylinder', $editing?->ar_od_cylinder ?? '') }}">
                                <input class="input-field" name="arOdAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('arOdAxis', $editing?->ar_od_axis ?? '') }}">
                            </div>
                        </div>
                        <div>
                            <label class="label">AR, auto-refraction (OS)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="arOsSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('arOsSphere', $editing?->ar_os_sphere ?? '') }}">
                                <input class="input-field" name="arOsCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('arOsCylinder', $editing?->ar_os_cylinder ?? '') }}">
                                <input class="input-field" name="arOsAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('arOsAxis', $editing?->ar_os_axis ?? '') }}">
                            </div>
                        </div>
                    </div>
                    {{-- Lensometer --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="label">Lensometer, existing glasses (OD)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="lensometerOdSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('lensometerOdSphere', $editing?->lensometer_od_sphere ?? '') }}">
                                <input class="input-field" name="lensometerOdCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('lensometerOdCylinder', $editing?->lensometer_od_cylinder ?? '') }}">
                                <input class="input-field" name="lensometerOdAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('lensometerOdAxis', $editing?->lensometer_od_axis ?? '') }}">
                            </div>
                        </div>
                        <div>
                            <label class="label">Lensometer, existing glasses (OS)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="lensometerOsSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('lensometerOsSphere', $editing?->lensometer_os_sphere ?? '') }}">
                                <input class="input-field" name="lensometerOsCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('lensometerOsCylinder', $editing?->lensometer_os_cylinder ?? '') }}">
                                <input class="input-field" name="lensometerOsAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('lensometerOsAxis', $editing?->lensometer_os_axis ?? '') }}">
                            </div>
                        </div>
                    </div>
                    {{-- Aided VA --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="label" for="aided-va-od">Aided VA, with glasses (VOD)</label>
                            <input class="input-field w-full" id="aided-va-od" name="aidedVaOd" type="text" maxlength="32" value="{{ old('aidedVaOd', $editing?->aided_va_od ?? '') }}">
                        </div>
                        <div>
                            <label class="label" for="aided-va-os">Aided VA, with glasses (VOS)</label>
                            <input class="input-field w-full" id="aided-va-os" name="aidedVaOs" type="text" maxlength="32" value="{{ old('aidedVaOs', $editing?->aided_va_os ?? '') }}">
                        </div>
                    </div>
                    {{-- PD --}}
                    <div class="max-w-xs">
                        <label class="label" for="pd-mm">PD, pupil distance (mm)</label>
                        <input class="input-field w-full" id="pd-mm" name="pdMm" type="text" maxlength="32" value="{{ old('pdMm', $editing?->pd_mm ?? '') }}">
                    </div>
                </div>

                {{-- 5. EYE PRESSURE --}}
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">EYE PRESSURE</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="iop-od">IOP (TOD)</label>
                            <input class="input-field w-full" id="iop-od" name="iopOd" type="text" maxlength="16" value="{{ old('iopOd', $editing?->iop_od ?? '') }}">
                        </div>
                        <div>
                            <label class="label" for="iop-os">IOP (TOS)</label>
                            <input class="input-field w-full" id="iop-os" name="iopOs" type="text" maxlength="16" value="{{ old('iopOs', $editing?->iop_os ?? '') }}">
                        </div>
                    </div>
                </div>

                {{-- 6. EXTERNAL AND ANTERIOR EXAMINATION --}}
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">EXTERNAL AND ANTERIOR EXAMINATION</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div><p class="text-xs font-medium text-slate-600 mb-2">RIGHT EYE (OD)</p></div>
                        <div><p class="text-xs font-medium text-slate-600 mb-2">LEFT EYE (OS)</p></div>
                    </div>
                    @php
                        $extFields = [
                            ['Lids','extLidsOd','extLidsOs','ext_lids_od','ext_lids_os'],
                            ['Conjunctiva','extConjunctivaOd','extConjunctivaOs','ext_conjunctiva_od','ext_conjunctiva_os'],
                            ['Cornea','extCorneaOd','extCorneaOs','ext_cornea_od','ext_cornea_os'],
                            ['AC, anterior chamber','extAcOd','extAcOs','ext_ac_od','ext_ac_os'],
                            ['Pupil','extPupilOd','extPupilOs','ext_pupil_od','ext_pupil_os'],
                            ['Lens','extLensOd','extLensOs','ext_lens_od','ext_lens_os'],
                        ];
                    @endphp
                    @foreach ($extFields as [$label,$odName,$osName,$odCol,$osCol])
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="label">{{ $label }} (OD)</label>
                                <input class="input-field w-full" name="{{ $odName }}" type="text" maxlength="255" value="{{ old($odName, $editing?->$odCol ?? '') }}">
                            </div>
                            <div>
                                <label class="label">{{ $label }} (OS)</label>
                                <input class="input-field w-full" name="{{ $osName }}" type="text" maxlength="255" value="{{ old($osName, $editing?->$osCol ?? '') }}">
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- 7. BACK OF THE EYE --}}
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">BACK OF THE EYE</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="fundus-od">Fundus (OD)</label>
                            <input class="input-field w-full" id="fundus-od" name="fundusOd" type="text" maxlength="255" value="{{ old('fundusOd', $editing?->fundus_od ?? '') }}">
                        </div>
                        <div>
                            <label class="label" for="fundus-os">Fundus (OS)</label>
                            <input class="input-field w-full" id="fundus-os" name="fundusOs" type="text" maxlength="255" value="{{ old('fundusOs', $editing?->fundus_os ?? '') }}">
                        </div>
                    </div>
                </div>

                {{-- 8. ASSESSMENT AND PRESCRIPTION --}}
                <div class="space-y-3">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">ASSESSMENT AND PRESCRIPTION</h3>
                    <div>
                        <label class="label" for="assessment">Ass, assessment / diagnostic findings</label>
                        <textarea class="input-field min-h-20" id="assessment" name="assessment" rows="3" maxlength="5000">{{ old('assessment', $editing?->assessment ?? '') }}</textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="label">Add, reading addition (OD)</label>
                            <input class="input-field w-full" name="addOd" type="text" maxlength="32" value="{{ old('addOd', $editing?->add_od ?? '') }}">
                        </div>
                        <div>
                            <label class="label">Add, reading addition (OS)</label>
                            <input class="input-field w-full" name="addOs" type="text" maxlength="32" value="{{ old('addOs', $editing?->add_os ?? '') }}">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="label">RX, prescription (OD)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="rxOdSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('rxOdSphere', $editing?->rx_od_sphere ?? '') }}">
                                <input class="input-field" name="rxOdCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('rxOdCylinder', $editing?->rx_od_cylinder ?? '') }}">
                                <input class="input-field" name="rxOdAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('rxOdAxis', $editing?->rx_od_axis ?? '') }}">
                            </div>
                        </div>
                        <div>
                            <label class="label">RX, prescription (OS)</label>
                            <div class="flex gap-1">
                                <input class="input-field" name="rxOsSphere" type="text" maxlength="16" placeholder="sphere" value="{{ old('rxOsSphere', $editing?->rx_os_sphere ?? '') }}">
                                <input class="input-field" name="rxOsCylinder" type="text" maxlength="16" placeholder="cylinder" value="{{ old('rxOsCylinder', $editing?->rx_os_cylinder ?? '') }}">
                                <input class="input-field" name="rxOsAxis" type="text" maxlength="8" placeholder="axis" value="{{ old('rxOsAxis', $editing?->rx_os_axis ?? '') }}">
                            </div>
                        </div>
                    </div>
                    {{-- Treatment given: repeatable lines, one per medicine; each prints on its own prescription row. --}}
                    <div class="space-y-3">
                        <div>
                            <span class="label">{{ __('clinical.treatmentGiven') }}</span>
                            <p class="mt-1 text-xs text-slate-500">{{ __('clinical.treatmentHint') }}</p>
                        </div>
                        <div id="treatment-lines" class="space-y-3">
                            @foreach ($treatmentRows as $treatmentIndex => $treatmentRow)
                                @include('clinical.partials.treatment-row', ['index' => $treatmentIndex, 'treatmentRow' => $treatmentRow])
                            @endforeach
                        </div>
                        @error('treatments')
                            <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                        @enderror
                        <button type="button" id="add-treatment" class="btn-secondary text-sm">+ {{ __('clinical.addTreatment') }}</button>
                        <template id="treatment-row-template">
                            @include('clinical.partials.treatment-row', ['index' => '__INDEX__', 'treatmentRow' => array_fill_keys(array_keys(\App\Support\Clinical\ClinicalValidation::TREATMENT_FIELDS), '')])
                        </template>
                    </div>
                    <div>
                        <label class="label" for="notes">Clinical notes</label>
                        <textarea class="input-field min-h-24" id="notes" name="notes" rows="4" maxlength="5000">{{ old('notes', $editing?->notes ?? '') }}</textarea>
                    </div>
                </div>

                {{-- 9. SICK LEAVE (printed medical certificate) --}}
                <div class="space-y-3">
                    <h3 class="text-sm font-semibold text-slate-800 border-b border-slate-200 pb-1">SICK LEAVE / MEDICAL CERTIFICATE</h3>
                    <p class="text-xs text-slate-500">Optional. When filled in, the visit can print a sick-leave medical certificate for the patient.</p>
                    <div>
                        <label class="label" for="sick-leave-reason">Reason for leave</label>
                        <textarea class="input-field min-h-16" id="sick-leave-reason" name="sickLeaveReason" rows="2" maxlength="2000">{{ old('sickLeaveReason', $editing?->sick_leave_reason ?? '') }}</textarea>
                        @error('sickLeaveReason')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="sick-leave-from">Sick leave from</label>
                            <input class="input-field" id="sick-leave-from" name="sickLeaveFrom" type="date" value="{{ old('sickLeaveFrom', $editing?->sick_leave_from?->format('Y-m-d') ?? '') }}">
                            @error('sickLeaveFrom')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="sick-leave-to">Sick leave to</label>
                            <input class="input-field" id="sick-leave-to" name="sickLeaveTo" type="date" value="{{ old('sickLeaveTo', $editing?->sick_leave_to?->format('Y-m-d') ?? '') }}">
                            @error('sickLeaveTo')<p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>@enderror
                        </div>
                    </div>
                </div>

                {{-- 10. BUTTON --}}
                <div>
                    <button type="submit" class="btn-primary">Save visit</button>
                </div>
            </form>
        </div>

        {{-- Visit history --}}
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.visitsTitle') }}</h2>
                <span class="text-xs text-slate-500">{{ __('clinical.visitsCount', ['count' => $visits->count()]) }}</span>
            </div>
            @if ($visits->isEmpty())
                <div class="card p-5 text-sm text-slate-500">{{ __('clinical.noVisits') }}</div>
            @else
                @foreach ($visits as $visit)
                    <article id="visit-{{ $visit->id }}" class="card p-5">
                        <details class="group visit-details">
                            <summary class="flex cursor-pointer list-none flex-wrap items-start justify-between gap-3">
                                <div class="flex items-start gap-2">
                                    <span class="mt-0.5 text-sm text-orange-700 transition-transform group-open:rotate-180" aria-hidden="true">▼</span>
                                    <div>
                                        <h3 class="text-sm font-semibold text-slate-800">{{ ClinicTime::formatInTz($visit->visit_date, $timezone, ['dateStyle' => 'medium']) }}</h3>
                                        <p class="mt-1 text-xs text-slate-500">{{ __('clinical.author') }}: {{ $visit->author?->name ?? '—' }} · {{ ClinicTime::formatInTz($visit->created_at, $timezone) }}</p>
                                    </div>
                                </div>
                            <div class="flex items-center gap-2">
                                @if ($visit->can_edit)
                                    <a href="{{ route('clinical.show', $patient->id) }}?edit={{ $visit->id }}#visit-form" class="text-xs font-medium text-orange-700 hover:underline">{{ __('common.edit') }}</a>
                                @else
                                    <span class="text-xs text-slate-400">{{ $visit->lock_reason === VisitEditPolicy::DAY_PASSED ? __('clinical.lockedDayPassed') : __('clinical.lockedNotAuthor') }}</span>
                                @endif
                                </div>
                            </summary>
                            <div class="mt-3 space-y-2">
                        @if ($visit->chief_complaint)<div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Chief complaint (C/C)</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->chief_complaint }}</p></div>@endif
                        @if ($visit->hpn_yes !== null || $visit->dm_yes !== null)
                            <div class="text-sm text-slate-700"><span class="font-medium">Hx HPN:</span> {{ $visit->hpn_yes === null ? '—' : ($visit->hpn_yes ? 'yes' : 'no') }}@if($visit->hpn_yes && $visit->hpn_details) ({{ $visit->hpn_details }})@endif; <span class="font-medium">Hx DM:</span> {{ $visit->dm_yes === null ? '—' : ($visit->dm_yes ? 'yes' : 'no') }}@if($visit->dm_yes && $visit->dm_details) ({{ $visit->dm_details }})@endif</div>
                        @endif
                        @if ($visit->assessment)<div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Ass (assessment)</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->assessment }}</p></div>@endif
                        @if (! empty($visit->treatments))
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.treatmentGiven') }}</p>
                                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-slate-700">
                                    @foreach ($visit->treatments as $treatment)
                                        @php
                                            $treatmentHead = trim(trim((string) ($treatment['drugName'] ?? '')).' '.trim((string) ($treatment['strength'] ?? '')).(! empty($treatment['dosageForm']) ? ' ('.trim((string) $treatment['dosageForm']).')' : ''));
                                            $treatmentParts = array_values(array_filter([$treatmentHead, $treatment['dose'] ?? null, $treatment['duration'] ?? null, ! empty($treatment['quantity']) ? __('clinical.quantity').': '.$treatment['quantity'] : null], static fn ($part): bool => $part !== null && trim((string) $part) !== ''));
                                        @endphp
                                        <li>{{ implode(' · ', $treatmentParts) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @elseif ($visit->rx_drugs)
                            <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.rxDrugs') }}</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->rx_drugs }}</p></div>
                        @endif
                        @if ($visit->notes)<div><p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Clinical notes</p><p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->notes }}</p></div>@endif
                        @if ($visit->sick_leave_from || $visit->sick_leave_to || $visit->sick_leave_reason)
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Sick leave</p>
                                <p class="mt-1 text-sm text-slate-700">
                                    {{ $visit->sick_leave_from?->format('Y-m-d') ?? '—' }} → {{ $visit->sick_leave_to?->format('Y-m-d') ?? '—' }}
                                    @if ($visit->sick_leave_reason)
                                        · {{ $visit->sick_leave_reason }}
                                    @endif
                                </p>
                            </div>
                        @endif

                        {{-- Printable forms for this visit: print-now links for all three,
                             plus saved copies a doctor may keep on the record. --}}
                        <div class="mt-3 pt-3 border-t border-slate-200">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('prescription.printableForms') }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ([
                                    \App\Models\PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => __('prescription.eyeCard'),
                                    \App\Models\PrescriptionForm::TYPE_PRESCRIPTION_PAPER => __('prescription.paper'),
                                    \App\Models\PrescriptionForm::TYPE_SICK_LEAVE => __('prescription.sickLeave'),
                                ] as $type => $label)
                                    <a href="{{ route('prescriptions.print', ['patient' => $patient->id, 'form' => $type, 'visit' => $visit->id]) }}"
                                       target="_blank" rel="noopener" class="btn-secondary btn-sm">
                                        {{ $label }} — {{ __('prescription.printNow') }}
                                    </a>
                                @endforeach
                            </div>
                            @if (auth()->user()?->isDoctor())
                                @if ($visit->prescriptionForms->isNotEmpty())
                                    <div class="space-y-1 mt-2">
                                        @foreach ($visit->prescriptionForms as $form)
                                            <div class="flex items-center gap-2 text-sm">
                                                <span class="text-slate-500">
                                                    {{ match ($form->form_type) {
                                                        'eye_prescription_card' => __('prescription.eyeCard'),
                                                        'sick_leave' => __('prescription.sickLeave'),
                                                        default => __('prescription.paper'),
                                                    } }}
                                                </span>
                                                <a href="{{ route('prescriptions.show', ['patient' => $patient->id, 'prescription' => $form->id]) }}?print=1" target="_blank" rel="noopener" class="text-xs font-medium text-orange-700 hover:underline">{{ __('common.print') }}</a>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="mt-2 flex flex-wrap items-start gap-2">
                                    @foreach ([
                                        \App\Models\PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => __('prescription.generateEyeCard'),
                                        \App\Models\PrescriptionForm::TYPE_PRESCRIPTION_PAPER => __('prescription.generatePaper'),
                                        \App\Models\PrescriptionForm::TYPE_SICK_LEAVE => __('prescription.generateSickLeave'),
                                    ] as $type => $label)
                                        <form method="POST" action="{{ route('clinical.prescriptions.store', [$patient->id, $visit->id]) }}">
                                            @csrf
                                            <input type="hidden" name="form_type" value="{{ $type }}">
                                            <button type="submit" class="btn-secondary btn-sm">{{ $label }}</button>
                                        </form>
                                    @endforeach
                                </div>
                                @if ($errors->has('form_type'))
                                    <p role="alert" class="mt-1 text-xs text-red-600">{{ field_error('form_type') }}</p>
                                @endif
                            @endif
                            </div>
                            </div>
                        </details>
                    </article>
                @endforeach
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var container = document.getElementById('treatment-lines');
    var addButton = document.getElementById('add-treatment');
    var template = document.getElementById('treatment-row-template');
    if (!container || !addButton || !template) {
        return;
    }

    function rows() {
        return Array.from(container.querySelectorAll('[data-treatment-row]'));
    }

    function reindex() {
        rows().forEach(function (row, i) {
            row.querySelectorAll('[name]').forEach(function (input) {
                input.name = input.name.replace(/treatments\[\d+\]/, 'treatments[' + i + ']');
            });
            row.querySelectorAll('[id]').forEach(function (input) {
                input.id = input.id.replace(/treatment-\d+-/, 'treatment-' + i + '-');
            });
            row.querySelectorAll('label[for]').forEach(function (label) {
                label.htmlFor = label.htmlFor.replace(/treatment-\d+-/, 'treatment-' + i + '-');
            });
        });
    }

    function bindRemove(row) {
        var button = row.querySelector('[data-remove-treatment]');
        if (!button) {
            return;
        }
        button.addEventListener('click', function () {
            if (rows().length <= 1) {
                row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
                return;
            }
            row.remove();
            reindex();
        });
    }

    rows().forEach(bindRemove);

    addButton.addEventListener('click', function () {
        var clone = template.content.firstElementChild.cloneNode(true);
        var index = rows().length;
        clone.querySelectorAll('[name]').forEach(function (input) {
            input.name = input.name.replace('__INDEX__', String(index));
        });
        clone.querySelectorAll('[id]').forEach(function (input) {
            input.id = input.id.replace('__INDEX__', String(index));
        });
        clone.querySelectorAll('label[for]').forEach(function (label) {
            label.htmlFor = label.htmlFor.replace('__INDEX__', String(index));
        });
        container.appendChild(clone);
        bindRemove(clone);
        var first = clone.querySelector('input[name$="[drugName]"]');
        if (first) {
            first.focus();
        }
    });
})();
</script>
@endpush
