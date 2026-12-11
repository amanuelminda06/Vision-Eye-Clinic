<?php

declare(strict_types=1);

namespace App\Support\Clinical;

use DateTimeImmutable;

/**
 * Validation for clinical profile and visit forms.
 */
final class ClinicalValidation
{
    public const MAX_HISTORY_CHARS = 5000;

    public const MAX_ALLERGY_CHARS = 2000;

    public const MAX_NOTE_CHARS = 5000;

    public const MAX_COMPLAINT_CHARS = 2000;

    public const MAX_ASSESSMENT_CHARS = 5000;

    public const MAX_DETAILS_CHARS = 2000;

    public const MAX_RX_DRUGS_CHARS = 5000;

    public const MAX_ACUITY_CHARS = 32;

    public const MAX_REFRACTION_CHARS = 16;

    public const MAX_AXIS_CHARS = 8;

    public const MAX_PD_CHARS = 32;

    public const MAX_SHORT_CHARS = 255;

    public const MAX_SICK_LEAVE_CHARS = 2000;

    /** Treatment lines per visit (one printed row each on the prescription paper). */
    public const MAX_TREATMENT_LINES = 20;

    public const MAX_DRUG_NAME_CHARS = 120;

    public const MAX_STRENGTH_CHARS = 32;

    public const MAX_DOSAGE_FORM_CHARS = 32;

    public const MAX_DOSE_CHARS = 60;

    public const MAX_DURATION_CHARS = 60;

    public const MAX_QUANTITY_CHARS = 32;

    /**
     * The six fields of one treatment line, in form/print order. Shared by
     * the visit form, the controller and the printed prescription.
     *
     * @var array<string, int> form key => max characters
     */
    public const TREATMENT_FIELDS = [
        'drugName' => self::MAX_DRUG_NAME_CHARS,
        'strength' => self::MAX_STRENGTH_CHARS,
        'dosageForm' => self::MAX_DOSAGE_FORM_CHARS,
        'dose' => self::MAX_DOSE_CHARS,
        'duration' => self::MAX_DURATION_CHARS,
        'quantity' => self::MAX_QUANTITY_CHARS,
    ];

    /**
     * @param  array{medicalHistory?: string, allergies?: string}  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>}
     */
    public static function profile(array $raw): array
    {
        $fields = [];

        $history = trim((string) ($raw['medicalHistory'] ?? ''));
        if (mb_strlen($history, 'UTF-8') > self::MAX_HISTORY_CHARS) {
            $fields['medicalHistory'] = 'tooLong';
        }

        $allergies = trim((string) ($raw['allergies'] ?? ''));
        if (mb_strlen($allergies, 'UTF-8') > self::MAX_ALLERGY_CHARS) {
            $fields['allergies'] = 'tooLong';
        }

        return [
            'fields' => $fields,
            'values' => [
                'medicalHistory' => $history === '' ? null : $history,
                'allergies' => $allergies === '' ? null : $allergies,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>}
     */
    public static function visit(array $raw, string $todayIso): array
    {
        $fields = [];

        $visitDate = trim((string) ($raw['visitDate'] ?? ''));
        if (! self::isValidDate($visitDate)) {
            $fields['visitDate'] = 'invalidDate';
        } elseif ($visitDate > $todayIso) {
            $fields['visitDate'] = 'afterToday';
        }

        // Boolean-ish yes/no for HPN/DM
        $hpnYes = self::normalizeYesNo($raw['hpnYes'] ?? '');
        $dmYes = self::normalizeYesNo($raw['dmYes'] ?? '');

        $values = [
            'visit_date' => $visitDate,
            'chief_complaint' => self::trimOrNull($raw['chiefComplaint'] ?? '', self::MAX_COMPLAINT_CHARS, 'chiefComplaint', $fields),
            'hpn_yes' => $hpnYes,
            'hpn_details' => null,
            'dm_yes' => $dmYes,
            'dm_details' => null,
        ];

        // HPN details required/allowed only if yes
        $hpnDetails = trim((string) ($raw['hpnDetails'] ?? ''));
        if ($hpnYes === true) {
            if (mb_strlen($hpnDetails, 'UTF-8') > self::MAX_DETAILS_CHARS) {
                $fields['hpnDetails'] = 'tooLong';
            }
            $values['hpn_details'] = $hpnDetails === '' ? null : $hpnDetails;
        } else {
            $values['hpn_details'] = null;
        }

        $dmDetails = trim((string) ($raw['dmDetails'] ?? ''));
        if ($dmYes === true) {
            if (mb_strlen($dmDetails, 'UTF-8') > self::MAX_DETAILS_CHARS) {
                $fields['dmDetails'] = 'tooLong';
            }
            $values['dm_details'] = $dmDetails === '' ? null : $dmDetails;
        } else {
            $values['dm_details'] = null;
        }

        // Map simple string fields
        $map = [
            'vaUnaidedOd' => ['va_unaided_od', self::MAX_ACUITY_CHARS],
            'vaUnaidedOs' => ['va_unaided_os', self::MAX_ACUITY_CHARS],
            'arOdSphere' => ['ar_od_sphere', self::MAX_REFRACTION_CHARS],
            'arOdCylinder' => ['ar_od_cylinder', self::MAX_REFRACTION_CHARS],
            'arOdAxis' => ['ar_od_axis', self::MAX_AXIS_CHARS],
            'arOsSphere' => ['ar_os_sphere', self::MAX_REFRACTION_CHARS],
            'arOsCylinder' => ['ar_os_cylinder', self::MAX_REFRACTION_CHARS],
            'arOsAxis' => ['ar_os_axis', self::MAX_AXIS_CHARS],
            'lensometerOdSphere' => ['lensometer_od_sphere', self::MAX_REFRACTION_CHARS],
            'lensometerOdCylinder' => ['lensometer_od_cylinder', self::MAX_REFRACTION_CHARS],
            'lensometerOdAxis' => ['lensometer_od_axis', self::MAX_AXIS_CHARS],
            'lensometerOsSphere' => ['lensometer_os_sphere', self::MAX_REFRACTION_CHARS],
            'lensometerOsCylinder' => ['lensometer_os_cylinder', self::MAX_REFRACTION_CHARS],
            'lensometerOsAxis' => ['lensometer_os_axis', self::MAX_AXIS_CHARS],
            'aidedVaOd' => ['aided_va_od', self::MAX_ACUITY_CHARS],
            'aidedVaOs' => ['aided_va_os', self::MAX_ACUITY_CHARS],
            'pdMm' => ['pd_mm', self::MAX_PD_CHARS],
            'iopOd' => ['iop_od', self::MAX_REFRACTION_CHARS],
            'iopOs' => ['iop_os', self::MAX_REFRACTION_CHARS],
            'extLidsOd' => ['ext_lids_od', self::MAX_SHORT_CHARS],
            'extLidsOs' => ['ext_lids_os', self::MAX_SHORT_CHARS],
            'extConjunctivaOd' => ['ext_conjunctiva_od', self::MAX_SHORT_CHARS],
            'extConjunctivaOs' => ['ext_conjunctiva_os', self::MAX_SHORT_CHARS],
            'extCorneaOd' => ['ext_cornea_od', self::MAX_SHORT_CHARS],
            'extCorneaOs' => ['ext_cornea_os', self::MAX_SHORT_CHARS],
            'extAcOd' => ['ext_ac_od', self::MAX_SHORT_CHARS],
            'extAcOs' => ['ext_ac_os', self::MAX_SHORT_CHARS],
            'extPupilOd' => ['ext_pupil_od', self::MAX_SHORT_CHARS],
            'extPupilOs' => ['ext_pupil_os', self::MAX_SHORT_CHARS],
            'extLensOd' => ['ext_lens_od', self::MAX_SHORT_CHARS],
            'extLensOs' => ['ext_lens_os', self::MAX_SHORT_CHARS],
            'fundusOd' => ['fundus_od', self::MAX_SHORT_CHARS],
            'fundusOs' => ['fundus_os', self::MAX_SHORT_CHARS],
            'assessment' => ['assessment', self::MAX_ASSESSMENT_CHARS],
            'addOd' => ['add_od', self::MAX_ACUITY_CHARS],
            'addOs' => ['add_os', self::MAX_ACUITY_CHARS],
            'rxOdSphere' => ['rx_od_sphere', self::MAX_REFRACTION_CHARS],
            'rxOdCylinder' => ['rx_od_cylinder', self::MAX_REFRACTION_CHARS],
            'rxOdAxis' => ['rx_od_axis', self::MAX_AXIS_CHARS],
            'rxOsSphere' => ['rx_os_sphere', self::MAX_REFRACTION_CHARS],
            'rxOsCylinder' => ['rx_os_cylinder', self::MAX_REFRACTION_CHARS],
            'rxOsAxis' => ['rx_os_axis', self::MAX_AXIS_CHARS],
            'rxDrugs' => ['rx_drugs', self::MAX_RX_DRUGS_CHARS],
            'notes' => ['notes', self::MAX_NOTE_CHARS],
        ];

        foreach ($map as $formKey => [$col, $max]) {
            $val = trim((string) ($raw[$formKey] ?? ''));
            if (mb_strlen($val, 'UTF-8') > $max) {
                $fields[$formKey] = 'tooLong';
            }
            $values[$col] = $val === '' ? null : $val;
        }

        // Sick leave (printed medical certificate). Both dates are optional;
        // when given they must be real dates and the period must not be
        // reversed. The reason is free text.
        $sickFrom = trim((string) ($raw['sickLeaveFrom'] ?? ''));
        $sickTo = trim((string) ($raw['sickLeaveTo'] ?? ''));

        if ($sickFrom !== '' && ! self::isValidDate($sickFrom)) {
            $fields['sickLeaveFrom'] = 'invalidDate';
        }
        if ($sickTo !== '' && ! self::isValidDate($sickTo)) {
            $fields['sickLeaveTo'] = 'invalidDate';
        }
        if (! isset($fields['sickLeaveFrom']) && ! isset($fields['sickLeaveTo']) && $sickFrom !== '' && $sickTo !== '' && $sickTo < $sickFrom) {
            $fields['sickLeaveTo'] = 'beforeStart';
        }

        $values['sick_leave_from'] = $sickFrom === '' ? null : $sickFrom;
        $values['sick_leave_to'] = $sickTo === '' ? null : $sickTo;
        $values['sick_leave_reason'] = self::trimOrNull(
            $raw['sickLeaveReason'] ?? '',
            self::MAX_SICK_LEAVE_CHARS,
            'sickLeaveReason',
            $fields,
        );

        // Treatment given: one line per medicine, each printed on its own
        // row. Blank lines (the empty template row) are dropped; a partly
        // filled line must at least name the drug.
        $values['treatments'] = self::treatments($raw['treatments'] ?? [], $fields);

        return ['fields' => $fields, 'values' => $values];
    }

    /**
     * Normalize submitted treatment rows to a list of lines, or null when
     * there are none. Every field is trimmed free text (doses and quantities
     * are written as the prescriber writes them, e.g. "1 drop twice daily").
     *
     * @return list<array<string, string|null>>|null
     */
    private static function treatments(mixed $raw, array &$fields): ?array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }

        if (! is_array($raw)) {
            $fields['treatments'] = 'required';

            return null;
        }

        $lines = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                $fields['treatments'] = 'required';

                continue;
            }

            $line = [];
            $isEmpty = true;

            foreach (self::TREATMENT_FIELDS as $key => $max) {
                $value = $row[$key] ?? '';
                $value = is_scalar($value) ? trim((string) $value) : '';

                if (mb_strlen($value, 'UTF-8') > $max && ! isset($fields['treatments'])) {
                    $fields['treatments'] = 'tooLong';
                }

                $line[$key] = $value === '' ? null : $value;
                $isEmpty = $isEmpty && $value === '';
            }

            if ($isEmpty) {
                continue;
            }

            if ($line['drugName'] === null && ! isset($fields['treatments'])) {
                $fields['treatments'] = 'required';
            }

            $lines[] = $line;
        }

        if (count($lines) > self::MAX_TREATMENT_LINES && ! isset($fields['treatments'])) {
            $fields['treatments'] = 'tooMany';
        }

        return $lines === [] ? null : $lines;
    }

    private static function normalizeYesNo(string $v): ?bool
    {
        $v = strtolower(trim($v));
        if ($v === 'yes' || $v === '1' || $v === 'true') {
            return true;
        }
        if ($v === 'no' || $v === '0' || $v === 'false') {
            return false;
        }

        return null;
    }

    private static function trimOrNull(string $v, int $max, string $field, array &$fields): ?string
    {
        $t = trim($v);
        if (mb_strlen($t, 'UTF-8') > $max) {
            $fields[$field] = 'tooLong';
        }

        return $t === '' ? null : $t;
    }

    private static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
