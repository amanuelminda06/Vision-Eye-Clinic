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

    $eyeRows = function ($visit) {
        $rx = function ($side) use ($visit): ?string {
            $out = '';
            $s = $visit->{"{$side}_eye_sphere"};
            $c = $visit->{"{$side}_eye_cylinder"};
            $a = $visit->{"{$side}_eye_axis"};
            if ($s !== null) {
                $out .= $s;
            }
            if ($c !== null) {
                $out .= '/'.$c;
            }
            if ($a !== null) {
                $out .= '@'.$a;
            }

            return $out !== '' ? $out : null;
        };

        return [
            __('clinical.visualAcuity') => [$visit->left_eye_visual_acuity, $visit->right_eye_visual_acuity],
            __('clinical.intraocularPressure') => [$visit->left_eye_intraocular_pressure, $visit->right_eye_intraocular_pressure],
            __('clinical.rx') => [$rx('left'), $rx('right')],
            __('clinical.findings') => [$visit->left_eye_findings, $visit->right_eye_findings],
            __('clinical.rxDrugs') => [$visit->left_eye_drugs, $visit->right_eye_drugs],
        ];
    };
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

        {{-- Medical history + allergies --}}
        <form method="POST" action="{{ route('clinical.profile.save', $patient->id) }}" class="card space-y-4 p-5">
            @csrf
            <div>
                <h2 class="text-sm font-semibold text-slate-800">{{ __('clinical.historyTitle') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.historyHint') }}</p>
            </div>

            <div>
                <label class="label" for="clinical-history">{{ __('clinical.medicalHistory') }}</label>
                <textarea class="input-field min-h-24" id="clinical-history" name="medicalHistory" rows="5" maxlength="5000"
                          @if ($errors->has('medicalHistory')) aria-invalid="true" @endif>{{ old('medicalHistory', $profile?->medical_history ?? '') }}</textarea>
                @error('medicalHistory')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>

            <div>
                <label class="label" for="clinical-allergies">{{ __('clinical.allergies') }}</label>
                <textarea class="input-field min-h-16" id="clinical-allergies" name="allergies" rows="3" maxlength="2000"
                          @if ($errors->has('allergies')) aria-invalid="true" @endif>{{ old('allergies', $profile?->allergies ?? '') }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('clinical.allergiesHint') }}</p>
                @error('allergies')
                    <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                @enderror
            </div>

            <button type="submit" class="btn-primary">{{ __('clinical.saveProfile') }}</button>
        </form>

        {{-- New / same-day edit visit form --}}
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
                  class="space-y-4">
                @csrf

                <div class="max-w-xs">
                    <label class="label" for="visit-date">{{ __('clinical.visitDate') }}</label>
                    <input class="input-field" id="visit-date" name="visitDate" type="date" max="{{ $today }}"
                           value="{{ $visitDateValue }}" @if ($errors->has('visitDate')) aria-invalid="true" @endif>
                    @error('visitDate')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <label class="label" for="visit-complaint">{{ __('clinical.chiefComplaint') }}</label>
                    <textarea class="input-field min-h-16" id="visit-complaint" name="chiefComplaint" rows="2" maxlength="2000"
                              @if ($errors->has('chiefComplaint')) aria-invalid="true" @endif>{{ old('chiefComplaint', $editing?->chief_complaint ?? '') }}</textarea>
                    @error('chiefComplaint')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <label class="label" for="visit-notes">{{ __('clinical.visitNotes') }}</label>
                    <textarea class="input-field min-h-24" id="visit-notes" name="notes" rows="4" maxlength="5000"
                              @if ($errors->has('notes')) aria-invalid="true" @endif>{{ old('notes', $editing?->notes ?? '') }}</textarea>
                    @error('notes')
                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                    @enderror
                </div>

                <div>
                    <h3 class="text-sm font-semibold text-slate-800">{{ __('clinical.eyeExamTitle') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ __('clinical.eyeExamHint') }}</p>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.eyeExamTitle') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                                <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            {{-- Visual acuity --}}
                            <tr>
                                <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.visualAcuity') }}</td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="leftEye-acuity" name="leftEyeVisualAcuity" type="text" maxlength="32"
                                           value="{{ old('leftEyeVisualAcuity', $editing?->left_eye_visual_acuity ?? '') }}">
                                </td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="rightEye-acuity" name="rightEyeVisualAcuity" type="text" maxlength="32"
                                           value="{{ old('rightEyeVisualAcuity', $editing?->right_eye_visual_acuity ?? '') }}">
                                </td>
                            </tr>
                            {{-- Intraocular pressure --}}
                            <tr>
                                <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.intraocularPressure') }}</td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="leftEye-iop" name="leftEyeIntraocularPressure" type="text" maxlength="16"
                                           value="{{ old('leftEyeIntraocularPressure', $editing?->left_eye_intraocular_pressure ?? '') }}">
                                </td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="rightEye-iop" name="rightEyeIntraocularPressure" type="text" maxlength="16"
                                           value="{{ old('rightEyeIntraocularPressure', $editing?->right_eye_intraocular_pressure ?? '') }}">
                                </td>
                            </tr>
                            {{-- RX (sphere/cylinder@axis) --}}
                            <tr>
                                <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.rx') }}</td>
                                <td class="px-3 py-2">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1">
                                            <input class="input-field" id="leftEye-sphere" name="leftEyeSphere" type="text" maxlength="16"
                                                   value="{{ old('leftEyeSphere', $editing?->left_eye_sphere ?? '') }}" placeholder="{{ __('clinical.sphere') }}">
                                            <input class="input-field" id="leftEye-cylinder" name="leftEyeCylinder" type="text" maxlength="16"
                                                   value="{{ old('leftEyeCylinder', $editing?->left_eye_cylinder ?? '') }}" placeholder="{{ __('clinical.cylinder') }}">
                                            <input class="input-field" id="leftEye-axis" name="leftEyeAxis" type="text" maxlength="8"
                                                   value="{{ old('leftEyeAxis', $editing?->left_eye_axis ?? '') }}" placeholder="{{ __('clinical.axis') }}">
                                        </div>
                                        <p class="text-[10px] text-slate-400">{{ __('clinical.sphere') }} / {{ __('clinical.cylinder') }} @ {{ __('clinical.axis') }}</p>
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-1">
                                            <input class="input-field" id="rightEye-sphere" name="rightEyeSphere" type="text" maxlength="16"
                                                   value="{{ old('rightEyeSphere', $editing?->right_eye_sphere ?? '') }}" placeholder="{{ __('clinical.sphere') }}">
                                            <input class="input-field" id="rightEye-cylinder" name="rightEyeCylinder" type="text" maxlength="16"
                                                   value="{{ old('rightEyeCylinder', $editing?->right_eye_cylinder ?? '') }}" placeholder="{{ __('clinical.cylinder') }}">
                                            <input class="input-field" id="rightEye-axis" name="rightEyeAxis" type="text" maxlength="8"
                                                   value="{{ old('rightEyeAxis', $editing?->right_eye_axis ?? '') }}" placeholder="{{ __('clinical.axis') }}">
                                        </div>
                                        <p class="text-[10px] text-slate-400">{{ __('clinical.sphere') }} / {{ __('clinical.cylinder') }} @ {{ __('clinical.axis') }}</p>
                                    </div>
                                </td>
                            </tr>
                            {{-- Diagnostic findings --}}
                            <tr>
                                <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.findings') }}</td>
                                <td class="px-3 py-2">
                                    <textarea class="input-field w-full min-h-16" id="leftEye-findings" name="leftEyeFindings" rows="2" maxlength="2000"
                                              @if ($errors->has('leftEyeFindings')) aria-invalid="true" @endif>{{ old('leftEyeFindings', $editing?->left_eye_findings ?? '') }}</textarea>
                                    @error('leftEyeFindings')
                                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                    @enderror
                                </td>
                                <td class="px-3 py-2">
                                    <textarea class="input-field w-full min-h-16" id="rightEye-findings" name="rightEyeFindings" rows="2" maxlength="2000"
                                              @if ($errors->has('rightEyeFindings')) aria-invalid="true" @endif>{{ old('rightEyeFindings', $editing?->right_eye_findings ?? '') }}</textarea>
                                    @error('rightEyeFindings')
                                        <p role="alert" class="mt-1 text-xs font-medium text-red-600">{{ field_error($message) }}</p>
                                    @enderror
                                </td>
                            </tr>
                            {{-- Rx drugs --}}
                            <tr>
                                <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ __('clinical.rxDrugs') }}</td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="leftEye-drugs" name="leftEyeDrugs" type="text" maxlength="2000"
                                           value="{{ old('leftEyeDrugs', $editing?->left_eye_drugs ?? '') }}">
                                </td>
                                <td class="px-3 py-2">
                                    <input class="input-field w-full" id="rightEye-drugs" name="rightEyeDrugs" type="text" maxlength="2000"
                                           value="{{ old('rightEyeDrugs', $editing?->right_eye_drugs ?? '') }}">
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <button type="submit" class="btn-primary">{{ $editing ? __('common.save') : __('clinical.saveVisit') }}</button>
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
                    @php
                        $rows = $eyeRows($visit);
                        $hasEyeData = false;
                        foreach ($rows as $pair) {
                            if (($pair[0] ?? null) !== null || ($pair[1] ?? null) !== null) {
                                $hasEyeData = true;
                                break;
                            }
                        }
                    @endphp
                    <article id="visit-{{ $visit->id }}" class="card space-y-3 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-800">
                                    {{ ClinicTime::formatInTz($visit->visit_date, $timezone, ['dateStyle' => 'medium']) }}
                                </h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ __('clinical.author') }}: {{ $visit->author?->name ?? '—' }}
                                    · {{ ClinicTime::formatInTz($visit->created_at, $timezone) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($visit->can_edit)
                                    <a href="{{ route('clinical.show', $patient->id) }}?edit={{ $visit->id }}#visit-form"
                                       class="text-xs font-medium text-orange-700 hover:underline">{{ __('common.edit') }}</a>
                                @else
                                    <span class="text-xs text-slate-400">
                                        {{ $visit->lock_reason === VisitEditPolicy::DAY_PASSED ? __('clinical.lockedDayPassed') : __('clinical.lockedNotAuthor') }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        @if ($visit->chief_complaint)
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.chiefComplaint') }}</p>
                                <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->chief_complaint }}</p>
                            </div>
                        @endif

                        @if ($visit->notes)
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('clinical.visitNotes') }}</p>
                                <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ $visit->notes }}</p>
                            </div>
                        @endif

                        @if ($hasEyeData)
                            <div class="overflow-hidden rounded-lg border border-slate-200">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.eyeExamTitle') }}</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.leftEye') }}</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('clinical.rightEye') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($rows as $label => $pair)
                                            @if (($pair[0] ?? null) !== null || ($pair[1] ?? null) !== null)
                                                <tr>
                                                    <td class="px-3 py-2 text-xs font-medium text-slate-500">{{ $label }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $pair[0] ?: '—' }}</td>
                                                    <td class="px-3 py-2 whitespace-pre-wrap text-slate-700">{{ $pair[1] ?: '—' }}</td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </article>
                @endforeach
            @endif
        </div>
    </div>

    <script>
        (function () {
            var cells = [
                { row: 0, col: 0, inputs: ['leftEye-acuity', 'rightEye-acuity'] },
                { row: 1, col: 0, inputs: ['leftEye-iop', 'rightEye-iop'] },
                { row: 2, col: 0, inputs: ['leftEye-sphere', 'leftEye-cylinder', 'leftEye-axis', 'rightEye-sphere', 'rightEye-cylinder', 'rightEye-axis'] },
                { row: 3, col: 0, inputs: ['leftEye-findings', 'rightEye-findings'] },
                { row: 4, col: 0, inputs: ['leftEye-drugs', 'rightEye-drugs'] },
            ];

            function focusCell(cellIdx, subIdx) {
                var cell = cells[cellIdx];
                var inputs = cell.inputs;
                var s = Math.max(0, Math.min(subIdx, inputs.length - 1));
                var el = document.getElementById(inputs[s]);
                if (el) {
                    el.focus();
                }
            }

            function cellIndex(row) {
                for (var i = 0; i < cells.length; i++) {
                    if (cells[i].row === row) {
                        return i;
                    }
                }
                return -1;
            }

            function locate(el) {
                for (var i = 0; i < cells.length; i++) {
                    var idx = cells[i].inputs.indexOf(el.id);
                    if (idx >= 0) {
                        return { cell: i, sub: idx };
                    }
                }
                return null;
            }

            document.addEventListener('keydown', function (e) {
                var el = document.activeElement;
                if (!el || !el.id) {
                    return;
                }
                var cur = locate(el);
                if (!cur) {
                    return;
                }

                var row = cells[cur.cell].row;
                var nSub = cells[cur.cell].inputs.length;

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    var nci = cellIndex(row + 1);
                    if (nci >= 0) {
                        var ni = Math.min(cur.sub, cells[nci].inputs.length - 1);
                        focusCell(nci, ni);
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    var pci = cellIndex(row - 1);
                    if (pci >= 0) {
                        var pi = Math.min(cur.sub, cells[pci].inputs.length - 1);
                        focusCell(pci, pi);
                    }
                } else if (e.key === 'ArrowRight') {
                    e.preventDefault();
                    if (cur.sub < nSub - 1) {
                        focusCell(cur.cell, cur.sub + 1);
                    } else {
                        var nci = cellIndex(row + 1);
                        if (nci >= 0) {
                            focusCell(nci, 0);
                        }
                    }
                } else if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    if (cur.sub > 0) {
                        focusCell(cur.cell, cur.sub - 1);
                    } else {
                        var pci = cellIndex(row - 1);
                        if (pci >= 0) {
                            focusCell(pci, cells[pci].inputs.length - 1);
                        }
                    }
                }
            });
        })();
    </script>
@endsection
