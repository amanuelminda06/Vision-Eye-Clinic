<?php

declare(strict_types=1);

namespace App\Support\Prescriptions;

use App\Support\Pdf\PdfWriter;

/**
 * Builds the three printable patient forms (eye prescription card,
 * prescription paper and sick-leave medical certificate) as self-contained
 * PDF byte strings.
 *
 * Signature lines are deliberately left blank: the doctor or the owner signs
 * the printed sheet by hand.
 *
 * The content is fixed by the clinic's printed forms: every label, column,
 * checkbox and protractor is placed on an absolute A4 grid. The look is a
 * quiet letterhead (Amharic + English clinic name, phones, address), small
 * letterspaced labels, hairline field rules and banded tables. Amharic runs
 * use the embedded Ethiopic font; Latin text uses the standard base fonts.
 */
final class PrescriptionForms
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    /** Quiet page margin — the printed forms sit inside a wide white frame. */
    private const M = 46.0;

    /** Label tone (mid gray) and form-rule tone. */
    private const LABEL_GRAY = 0.40;

    private const FIELD_RULE = 0.62;

    private const GRID = 0.62;

    /** Header band fill behind table headings. */
    private const BAND = 0.945;

    private const LABEL_TRACK = 0.7;

    /** The lens-option checkboxes, three columns of four. */
    public const LENS_OPTIONS = [
        ['Photochromic', 'Plastic', 'Separate'],
        ['Reading Only', 'Progressive', 'Scratch Resistant'],
        ['Bifocal', 'Blue Block Lens', 'Polarized'],
        ['Glare Free', 'Hi-Index', 'Full Time Wear'],
    ];

    private function fontPath(): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/noto-sans-ethiopic-subset.ttf';
    }

    // ------------------------------------------------------------------
    // Form 1 — Eye prescription card
    // ------------------------------------------------------------------

    /** Eye prescription card (single page). */
    public function eyeCard(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Date and card number sit in the top-right corner, as on the pad.
        $this->field($w, self::right() - 316.0, $y, 'Date', (string) ($d['date'] ?? ''), 150.0);
        $this->field($w, self::right() - 150.0, $y, 'Card No', (string) ($d['cardNo'] ?? ''), 150.0);
        $y -= 24.0;

        $this->field($w, self::left(), $y, 'Name', (string) ($d['name'] ?? ''), 308.0);
        $this->field($w, self::left() + 330.0, $y, 'Age', (string) ($d['age'] ?? ''), 68.0);
        $this->field($w, self::left() + 420.0, $y, 'Sex', (string) ($d['sex'] ?? ''), 79.0);
        $y -= 18.0;

        // ---- Protractors above the two eye columns ----
        $usable = self::usable();
        $labelW = 56.0;
        $colW = ($usable - $labelW) / 10.0;
        $tableX = self::left();
        $rightCx = $tableX + $labelW + 2.5 * $colW;
        $leftCx = $tableX + $labelW + 7.5 * $colW;

        $radius = 74.0;
        $baseY = $y - $radius - 18.0;
        $this->protractor($w, $rightCx, $baseY, $radius);
        $this->protractor($w, $leftCx, $baseY, $radius);

        // ---- Rx grid ----
        $top = $baseY - 16.0;
        $bottom = $this->eyeGrid($w, $tableX, $top, $usable, $labelW, $colW, $d);

        // ---- PD ----
        $y = $bottom - 26.0;
        $this->field($w, self::left(), $y, 'Distance PD', (string) ($d['distancePd'] ?? ''), 160.0, 'mm');
        $this->field($w, self::left() + 250.0, $y, 'Near PD', (string) ($d['nearPd'] ?? ''), 160.0, 'mm');

        // ---- Lens options: three columns of four ----
        $y -= 40.0;
        $box = 8.6;
        $pitch = 40.0;
        $columnX = [self::left(), self::left() + 172.0, self::left() + 344.0];
        foreach (self::LENS_OPTIONS as $rowIndex => $row) {
            $rowY = $y - $rowIndex * $pitch;
            foreach ($row as $columnIndex => $label) {
                $w->checkbox($columnX[$columnIndex], $rowY - 1.0, $box, false, 0.55, 0.35);
                $w->writeTextAt($label, $columnX[$columnIndex] + 14.0, $rowY + 1.6, 8.6, 'F1');
            }
        }

        // ---- Prescribed by / sign ----
        $this->field($w, self::left(), 196.0, 'Prescribed by', (string) ($d['prescribedBy'] ?? ''), 300.0);

        $signY = 130.0;
        $this->label($w, 'Sign', self::left(), $signY);
        $this->rule($w, self::left() + 62.0, $signY - 3.0, self::left() + 320.0, 0.5, self::FIELD_RULE);

        return $w->output();
    }

    /**
     * The two-group Rx grid: RIGHT EYE / LEFT EYE, one column per measure.
     *
     * @return float the bottom edge of the grid
     */
    private function eyeGrid(PdfWriter $w, float $x, float $top, float $width, float $labelW, float $colW, array $d): float
    {
        $groupH = 20.0;
        $headH = 17.0;
        $rowH = 34.0;
        $rows = [$groupH, $headH, $rowH, $rowH];
        $height = array_sum($rows);
        $bottom = $top - $height;

        // Banded headings.
        $w->fillRect($x, $top - $groupH, $width, $groupH, self::BAND);
        $w->fillRect($x, $top - $groupH - $headH, $width, $headH, self::BAND);

        // Outer frame and horizontal rules.
        $w->rect($x, $bottom, $width, $height, 0.8, 0.25);
        $edge = $top - $groupH;
        $w->line($x, $edge, $x + $width, $edge, 0.7, self::GRID);
        $edge -= $headH;
        $w->line($x, $edge, $x + $width, $edge, 0.4, self::GRID);
        $edge -= $rowH;
        $w->line($x, $edge, $x + $width, $edge, 0.4, self::GRID);

        // Verticals: label column, the group divide, then each measure column.
        $w->line($x + $labelW, $top, $x + $labelW, $bottom, 0.7, self::GRID);
        $groupX = $x + $labelW + 5 * $colW;
        $w->line($groupX, $top, $groupX, $bottom, 0.8, 0.25);
        for ($i = 1; $i < 10; $i++) {
            if ($i === 5) {
                continue;
            }
            $cx = $x + $labelW + $i * $colW;
            $w->line($cx, $top, $cx, $bottom, 0.4, self::GRID);
        }

        // Group titles.
        $groupBaseline = $top - $groupH / 2.0 - 3.0;
        $w->writeTrackedTextAt('RIGHT EYE', $x + $labelW + 2.5 * $colW, $groupBaseline, 8.6, 1.5, 'F3', 'center');
        $w->writeTrackedTextAt('LEFT EYE', $x + $labelW + 7.5 * $colW, $groupBaseline, 8.6, 1.5, 'F3', 'center');

        // Measure labels.
        $headBaseline = $top - $groupH - $headH / 2.0 - 2.4;
        $measures = ['VISION', 'SPH', 'CYL', 'AXIS', 'VA'];
        foreach ([0, 5] as $groupOffset) {
            foreach ($measures as $i => $label) {
                $cx = $x + $labelW + ($groupOffset + $i + 0.5) * $colW;
                $w->writeTrackedTextAt($label, $cx, $headBaseline, 6.6, 0.7, 'F1', 'center');
            }
        }

        // Row labels and values.
        $data = [
            'Distant' => ['odDistantVision', 'odDistantSph', 'odDistantCyl', 'odDistantAxis', 'odDistantVa',
                'osDistantVision', 'osDistantSph', 'osDistantCyl', 'osDistantAxis', 'osDistantVa'],
            'Close' => ['odCloseVision', 'odCloseSph', 'odCloseCyl', 'odCloseAxis', 'odCloseVa',
                'osCloseVision', 'osCloseSph', 'osCloseCyl', 'osCloseAxis', 'osCloseVa'],
        ];

        $rowTop = $top - $groupH - $headH;
        foreach ($data as $label => $keys) {
            $baseline = $rowTop - $rowH / 2.0 - 3.2;
            $w->writeTrackedTextAt(mb_strtoupper($label), $x + 9.0, $baseline, 7.2, self::LABEL_TRACK, 'F1');
            foreach ($keys as $i => $key) {
                $value = trim((string) ($d[$key] ?? ''));
                if ($value === '') {
                    continue;
                }
                $cx = $x + $labelW + ($i + 0.5) * $colW;
                $w->writeTextAt($value, $cx, $baseline, 8.4, 'F1', 'center');
            }
            $rowTop -= $rowH;
        }

        return $bottom;
    }

    // ------------------------------------------------------------------
    // Form 2 — Prescription paper
    // ------------------------------------------------------------------

    /** Prescription paper (single page). */
    public function prescriptionPaper(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Title with a short accent rule.
        $w->writeTrackedTextAt('PRESCRIPTION PAPER', self::cx(), $y, 14.5, 2.4, 'F3', 'center');
        $y -= 7.0;
        $this->rule($w, self::cx() - 86.0, $y, self::cx() + 86.0, 0.9, 0.2);
        $y -= 32.0;

        // Identity.
        $this->fieldsRow($w, $y, [
            ['Date', (string) ($d['date'] ?? ''), 1.0],
            ['Patient name', (string) ($d['patientName'] ?? ''), 1.75],
            ['Age', (string) ($d['age'] ?? ''), 0.45],
            ['Sex', (string) ($d['sex'] ?? ''), 0.55],
        ]);
        $y -= 24.0;

        // Weight + card number, with the admission checkboxes on the right.
        $this->field($w, self::left(), $y, 'Weight', (string) ($d['weight'] ?? ''), 96.0);
        $this->field($w, self::left() + 116.0, $y, 'Card No', (string) ($d['cardNo'] ?? ''), 120.0);
        $this->checkboxes($w, self::left() + 300.0, $y + 2.0, [['Inpatient', 'Outpatient'], ['Start', 'Refill']]);
        $y -= 24.0;

        // Address block.
        $this->fieldsRow($w, $y, [
            ['Address', (string) ($d['address'] ?? ''), 1.4],
            ['Region', (string) ($d['region'] ?? ''), 0.85],
            ['Town', (string) ($d['town'] ?? ''), 1.0],
        ]);
        $y -= 24.0;
        $this->fieldsRow($w, $y, [
            ['Woreda', (string) ($d['woreda'] ?? ''), 0.9],
            ['Kebele', (string) ($d['kebele'] ?? ''), 0.85],
            ['House No.', (string) ($d['houseNo'] ?? ''), 0.85],
            ['Tel. No.', (string) ($d['telNo'] ?? ''), 1.0],
        ]);
        $y -= 24.0;

        // Diagnosis.
        $this->field($w, self::left(), $y, 'Diagnosis (ICD Code No.)', (string) ($d['diagnosis'] ?? ''), self::usable());
        $y -= 32.0;

        // Treatment grid.
        $tableBottom = $this->treatmentGrid($w, self::left(), $y, self::usable(), $d);

        // Dispenser's line beside the total.
        $dispenserY = $tableBottom - 34.0;
        $this->label($w, "Dispenser's", self::right() - 150.0, $dispenserY);
        $this->rule($w, self::right() - 150.0, $dispenserY - 3.0, self::right(), 0.5, self::FIELD_RULE);

        // Prescriber's block, anchored near the foot of the page.
        $this->rule($w, self::left(), 232.0, self::right(), 0.4, 0.78);
        $this->label($w, "Prescriber's", self::left(), 220.0);
        $this->field($w, self::left(), 196.0, 'Full name', (string) ($d['prescriberName'] ?? ''), 330.0);
        $this->field($w, self::left(), 174.0, 'Qualification', (string) ($d['prescriberQualification'] ?? ''), 330.0);
        $this->field($w, self::left(), 152.0, 'Registration', (string) ($d['prescriberRegistration'] ?? ''), 330.0);

        $this->label($w, 'Signature', self::left(), 118.0);
        $this->rule($w, self::left() + 104.0, 115.0, self::left() + 340.0, 0.5, self::FIELD_RULE);

        // Side note, reading up the right edge as on the pad.
        $w->writeRotatedTextAt('see overleaf', self::right() + 9.0, 96.0, 90, 6.6, 'F1');

        return $w->output();
    }

    // ------------------------------------------------------------------
    // Form 3 — Sick leave / medical certificate
    // ------------------------------------------------------------------

    /** Medical certificate for sick leave (single page). */
    public function sickLeave(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Title with a short accent rule, as on the other two forms.
        $w->writeTrackedTextAt('MEDICAL CERTIFICATE', self::cx(), $y, 15.0, 2.6, 'F3', 'center');
        $y -= 7.0;
        $this->rule($w, self::cx() - 116.0, $y, self::cx() + 116.0, 0.9, 0.2);
        $y -= 15.0;
        $w->writeTrackedTextAt('SICK LEAVE / LEAVE OF ABSENCE', self::cx(), $y, 7.8, 1.5, 'F1', 'center', self::LABEL_GRAY);
        $y -= 30.0;

        // Issue date and card number.
        $this->fieldsRow($w, $y, [
            ['Date', (string) ($d['date'] ?? ''), 1.0],
            ['Card No', (string) ($d['cardNo'] ?? ''), 1.0],
        ]);
        $y -= 36.0;

        $w->writeTextAt('To whom it may concern,', self::left(), $y, 10.4, 'F1');
        $y -= 22.0;

        // The certification sentence, with the patient's identifying details.
        $name = trim((string) ($d['name'] ?? '')) ?: '—';
        $cardNo = trim((string) ($d['cardNo'] ?? '')) ?: '—';
        $age = trim((string) ($d['age'] ?? '')) ?: '—';
        $sex = trim((string) ($d['sex'] ?? ''));
        $like = $sex === '' || $sex === '—' ? '' : ' '.mb_strtolower($sex);
        $examined = trim((string) ($d['date'] ?? '')) ?: '—';

        $intro = "This is to certify that {$name}, Card No {$cardNo}, a {$age}-year-old{$like} patient, "
            ."was examined at our clinic on {$examined}.";
        $y = $this->paragraph($w, $intro, self::left(), $y, self::usable(), 9.8, 14.0);
        $y -= 18.0;

        // Diagnosis.
        $this->label($w, 'Diagnosis (ICD Code No.)', self::left(), $y);
        $y -= 16.0;
        $y = $this->paragraph($w, (string) ($d['diagnosis'] ?? ''), self::left(), $y, self::usable(), 9.8, 14.0);
        $this->rule($w, self::left(), $y + 4.0, self::right(), 0.4, 0.78);
        $y -= 24.0;

        // Reason for the leave.
        $this->label($w, 'Reason for leave', self::left(), $y);
        $y -= 16.0;
        $y = $this->paragraph($w, (string) ($d['sickLeaveReason'] ?? ''), self::left(), $y, self::usable(), 9.8, 14.0);
        $this->rule($w, self::left(), $y + 4.0, self::right(), 0.4, 0.78);
        $y -= 26.0;

        // The advised leave period.
        $this->fieldsRow($w, $y, [
            ['Sick leave from', (string) ($d['sickLeaveFrom'] ?? ''), 1.0],
            ['to', (string) ($d['sickLeaveTo'] ?? ''), 1.0],
            ['Total days', (string) ($d['sickLeaveDays'] ?? ''), 0.65],
        ]);
        $y -= 26.0;

        $this->field($w, self::left(), $y, 'May resume duty on', (string) ($d['resumeDate'] ?? ''), 230.0);
        $y -= 26.0;

        $this->field($w, self::left(), $y, 'Issued on', (string) ($d['date'] ?? ''), 230.0);
        $y -= 40.0;
        $this->paragraph(
            $w,
            'This certificate is issued at the patient\'s request and may be presented to any authority that requires it.',
            self::left(),
            $y,
            self::usable(),
            9.4,
            13.0,
        );

        // Prescriber's block, anchored near the foot of the page.
        $this->rule($w, self::left(), 232.0, self::right(), 0.4, 0.78);
        $this->label($w, 'Certified by', self::left(), 220.0);
        $this->field($w, self::left(), 196.0, 'Full name', (string) ($d['prescriberName'] ?? ''), 330.0);
        $this->field($w, self::left(), 174.0, 'Qualification', (string) ($d['prescriberQualification'] ?? ''), 330.0);
        $this->field($w, self::left(), 152.0, 'Registration', (string) ($d['prescriberRegistration'] ?? ''), 330.0);

        $this->label($w, 'Signature', self::left(), 118.0);
        $this->rule($w, self::left() + 104.0, 115.0, self::left() + 340.0, 0.5, self::FIELD_RULE);

        // Clinic stamp box, bottom right.
        $stampX = self::right() - 150.0;
        $w->rect($stampX, 96.0, 150.0, 110.0, 0.5, 0.60);
        $w->writeTrackedTextAt('CLINIC STAMP', $stampX + 75.0, 103.0, 6.2, 0.9, 'F1', 'center', 0.55);

        return $w->output();
    }

    /**
     * The treatment grid: a wide treatment column and a price column split
     * into a narrow amount sub-column, with a total row across the bottom.
     *
     * @return float the bottom edge of the grid
     */
    private function treatmentGrid(PdfWriter $w, float $x, float $top, float $width, array $d): float
    {
        $headerH = 34.0;
        $amountHeadH = 15.0;
        $rowH = 21.0;
        $blankRows = 11;
        $totalH = 22.0;

        $leftW = round($width * 0.655, 2);
        $amountW = round($width * 0.135, 2);
        $priceW = round($width - $leftW - $amountW, 2);

        $xLeft = $x;
        $xPrice = $xLeft + $leftW;
        $xAmount = $xPrice + $priceW;
        $xRight = $x + $width;

        $bodyTop = $top - $headerH - $amountHeadH;
        $bodyBottom = $bodyTop - $blankRows * $rowH;
        $bottom = $bodyBottom - $totalH;

        // Headings.
        $w->fillRect($xLeft, $top - $headerH, $width, $headerH, self::BAND);
        $w->fillRect($xPrice, $top - $headerH - $amountHeadH, $priceW + $amountW, $amountHeadH, self::BAND);
        $w->fillRect($xLeft, $bodyBottom - $totalH, $width, $totalH, self::BAND);

        $w->writeTextAt('Treatment given (Drug name, strength, dosage', $xLeft + 8.0, $top - 14.0, 7.6, 'F1');
        $w->writeTextAt('form, dose, duration & quantity)', $xLeft + 8.0, $top - 25.0, 7.6, 'F1');
        $w->writeTextAt('Price of each item', $xPrice + 8.0, $top - 14.0, 7.6, 'F1');
        $w->writeTextAt("(for dispenser's use only)", $xPrice + 8.0, $top - 25.0, 7.6, 'F1');
        $w->writeTrackedTextAt('AMOUNT', $xAmount + $amountW / 2.0, $top - $headerH - 10.4, 6.4, 0.6, 'F1', 'center', self::LABEL_GRAY);

        // Frame + rows.
        $w->rect($xLeft, $bottom, $width, $top - $bottom, 0.8, 0.25);
        $w->line($xLeft, $top - $headerH, $xRight, $top - $headerH, 0.7, self::GRID);
        $w->line($xPrice, $top - $headerH, $xPrice, $bottom, 0.7, 0.25);
        $w->line($xPrice, $top - $headerH - $amountHeadH, $xRight, $top - $headerH - $amountHeadH, 0.4, self::GRID);
        $w->line($xAmount, $top - $headerH, $xAmount, $bodyBottom, 0.5, self::GRID);
        $w->line($xLeft, $bodyBottom, $xRight, $bodyBottom, 0.7, self::GRID);

        for ($i = 1; $i <= $blankRows; $i++) {
            $lineY = $bodyTop - $i * $rowH;
            if ($lineY <= $bodyBottom + 0.01) {
                continue;
            }
            $w->line($xLeft, $lineY, $xRight, $lineY, 0.4, self::GRID);
        }

        // Total row.
        $totalBaseline = $bodyBottom - $totalH / 2.0 - 2.8;
        $w->writeTrackedTextAt('TOTAL', $xPrice - 10.0, $totalBaseline, 7.4, 1.0, 'F3', 'right');
        $w->line($xAmount, $bodyBottom, $xAmount, $bottom, 0.5, self::GRID);

        return $bottom;
    }

    // ------------------------------------------------------------------
    // Shared letterhead + field furniture
    // ------------------------------------------------------------------

    /** Clinic letterhead: Amharic + English name, a double rule, phones and address. */
    private function letterhead(PdfWriter $w, array $d): float
    {
        $y = self::PAGE_H - 54.0;

        $w->writeMixedTextAt(
            (string) ($d['clinicNameAm'] ?? ''),
            self::cx(),
            $y,
            13.5,
            'F1',
            'center',
        );

        $y -= 22.0;
        $w->writeTrackedTextAt(
            mb_strtoupper((string) ($d['clinicNameEn'] ?? '')),
            self::cx(),
            $y,
            12.4,
            2.3,
            'F3',
            'center',
        );

        $y -= 7.0;
        $w->line(self::left(), $y, self::right(), $y, 0.9, 0.15);
        $y -= 13.0;

        $phone = trim((string) ($d['clinicPhone'] ?? ''));
        $address = trim((string) ($d['clinicAddress'] ?? ''));
        if ($phone !== '') {
            $w->writeTextAt($phone, self::left(), $y, 7.8, 'F1');
        }
        if ($address !== '') {
            $w->writeMixedTextAt($address, self::right(), $y, 7.8, 'F1', 'right');
        }

        $y -= 6.0;
        $w->line(self::left(), $y, self::right(), $y, 0.35, 0.62);

        return $y - 30.0;
    }

    /** A designed field: tiny letterspaced label, value, hairline rule. */
    private function field(
        PdfWriter $w,
        float $x,
        float $y,
        string $label,
        string $value,
        float $width,
        string $suffix = '',
    ): void {
        $this->label($w, $label, $x, $y);

        $labelW = $w->trackedWidth(mb_strtoupper($label), 6.8, self::LABEL_TRACK);
        $fieldX = $x + $labelW + 10.0;
        $ruleEnd = $suffix === '' ? $x + $width : $x + $width - 22.0;

        $this->rule($w, $fieldX, $y - 3.0, $ruleEnd, 0.5, self::FIELD_RULE);

        if ($value !== '') {
            $w->writeTextAt($value, $fieldX + 3.0, $y + 0.4, 8.8, 'F1');
        }
        if ($suffix !== '') {
            $w->writeTextAt($suffix, $x + $width, $y + 0.4, 7.4, 'F1', 'right');
        }
    }

    /** Lay several fields across one line, splitting the width by weight. */
    private function fieldsRow(PdfWriter $w, float $y, array $fields, float $gap = 16.0): void
    {
        $weights = array_map(fn (array $f): float => (float) $f[2], $fields);
        $available = self::usable() - $gap * (count($fields) - 1);
        $total = max(0.001, array_sum($weights));

        $x = self::left();
        foreach ($fields as $field) {
            $width = $available * ((float) $field[2] / $total);
            $this->field($w, $x, $y, (string) $field[0], (string) $field[1], $width);
            $x += $width + $gap;
        }
    }

    /** A small letterspaced caption in the label tone. */
    private function label(PdfWriter $w, string $text, float $x, float $y, float $size = 6.8): void
    {
        $w->writeTrackedTextAt(mb_strtoupper($text), $x, $y, $size, self::LABEL_TRACK, 'F1', 'left', self::LABEL_GRAY);
    }

    private function checkboxes(PdfWriter $w, float $x, float $y, array $rows, float $columnGap = 78.0, float $rowGap = 16.0): void
    {
        $box = 8.4;
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $text) {
                $bx = $x + $columnIndex * $columnGap;
                $by = $y - $rowIndex * $rowGap;
                $w->checkbox($bx, $by - 1.0, $box, false, 0.55, 0.35);
                $w->writeTextAt($text, $bx + $box + 5.0, $by + 1.6, 8.2, 'F1');
            }
        }
    }

    /** Semicircular protractor: 0-180 scale, 90 at the top, numbered every 10 degrees. */
    private function protractor(PdfWriter $w, float $cx, float $baseY, float $r): void
    {
        $hub = $r * 0.40;

        // Arc.
        $arc = [];
        for ($deg = 180; $deg >= 0; $deg--) {
            $arc[] = self::polar($cx, $baseY, $r, $deg);
        }
        $w->polyline($arc, 0.7, 0.2);

        // Hub arc and the baseline either side of it.
        $hubArc = [];
        for ($deg = 180; $deg >= 0; $deg -= 3) {
            $hubArc[] = self::polar($cx, $baseY, $hub, $deg);
        }
        $w->polyline($hubArc, 0.5, 0.55);
        $w->line($cx - $r - 3.0, $baseY, $cx - $hub, $baseY, 0.7, 0.2);
        $w->line($cx + $hub, $baseY, $cx + $r + 3.0, $baseY, 0.7, 0.2);

        // Fan lines every 10 degrees, from the hub out to the number ring.
        for ($deg = 0; $deg <= 180; $deg += 10) {
            [$ix, $iy] = self::polar($cx, $baseY, $hub, $deg);
            [$ox, $oy] = self::polar($cx, $baseY, $r - 26.0, $deg);
            $w->line($ix, $iy, $ox, $oy, 0.4, 0.45);
        }

        // Tick band just inside the arc.
        for ($deg = 0; $deg <= 180; $deg++) {
            $length = $deg % 10 === 0 ? 6.0 : ($deg % 5 === 0 ? 3.8 : 2.2);
            [$ax, $ay] = self::polar($cx, $baseY, $r, $deg);
            [$bx, $by] = self::polar($cx, $baseY, $r - $length, $deg);
            $w->line($ax, $ay, $bx, $by, $deg % 10 === 0 ? 0.45 : 0.3, 0.35);
        }

        // Numbers every 10 degrees, upright so they stay crisp at print size.
        for ($deg = 0; $deg <= 180; $deg += 10) {
            [$nx, $ny] = self::polar($cx, $baseY, $r - 15.0, $deg);
            $ny = max($ny, $baseY + 6.0);
            $w->writeTextAt((string) $deg, $nx, $ny - 1.75, 5.0, 'F1', 'center');
        }
    }

    /** Write a wrapped paragraph, mixed Latin/Ethiopic, and return the next baseline. */
    private function paragraph(PdfWriter $w, string $text, float $x, float $y, float $width, float $size = 9.8, float $lineHeight = 14.0): float
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '') {
            return $y;
        }

        $maxChars = max(1, (int) floor($width / (0.55 * $size)));
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
            }

            while (mb_strlen($word) > $maxChars) {
                $lines[] = mb_substr($word, 0, $maxChars);
                $word = mb_substr($word, $maxChars);
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        foreach ($lines as $line) {
            $w->writeMixedTextAt($line, $x, $y, $size, 'F1');
            $y -= $lineHeight;
        }

        return $y;
    }

    private function rule(PdfWriter $w, float $x1, float $y, float $x2, float $width, float $gray): void
    {
        $w->line($x1, $y, $x2, $y, $width, $gray);
    }

    /** @return array{0: float, 1: float} */
    private static function polar(float $cx, float $baseY, float $r, float $deg): array
    {
        $rad = deg2rad($deg);

        return [$cx + $r * cos($rad), $baseY + $r * sin($rad)];
    }

    private static function usable(): float
    {
        return self::PAGE_W - 2 * self::M;
    }

    private static function left(): float
    {
        return self::M;
    }

    private static function right(): float
    {
        return self::PAGE_W - self::M;
    }

    private static function cx(): float
    {
        return self::PAGE_W / 2.0;
    }
}
