<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Clinical\ClinicalValidation;
use PHPUnit\Framework\TestCase;

/**
 * Treatment-given lines on a clinical visit: trimmed free text per field,
 * blank template rows dropped, a partly filled line must name the drug.
 */
class ClinicalValidationTest extends TestCase
{
    private function visitWithTreatments(mixed $treatments): array
    {
        return ClinicalValidation::visit([
            'visitDate' => '2026-12-10',
            'treatments' => $treatments,
        ], '2026-12-10');
    }

    public function test_treatments_are_trimmed_and_blank_rows_dropped(): void
    {
        $result = $this->visitWithTreatments([
            [
                'drugName' => '  Timolol ',
                'strength' => '0.5%',
                'dosageForm' => 'eye drops',
                'dose' => '1 drop twice daily',
                'duration' => '4 weeks',
                'quantity' => '1 bottle',
            ],
            ['drugName' => '', 'strength' => '', 'dosageForm' => '', 'dose' => '', 'duration' => '', 'quantity' => ''],
            ['drugName' => 'Amoxicillin', 'dose' => '500mg three times daily'],
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame([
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
                'strength' => null,
                'dosageForm' => null,
                'dose' => '500mg three times daily',
                'duration' => null,
                'quantity' => null,
            ],
        ], $result['values']['treatments']);
    }

    public function test_no_treatment_rows_means_no_treatments(): void
    {
        $result = $this->visitWithTreatments([
            ['drugName' => ' ', 'strength' => ''],
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertNull($result['values']['treatments']);
    }

    public function test_sparse_row_indexes_are_reindexed_in_order(): void
    {
        $result = $this->visitWithTreatments([
            4 => ['drugName' => 'First'],
            9 => ['drugName' => 'Second'],
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame('First', $result['values']['treatments'][0]['drugName']);
        $this->assertSame('Second', $result['values']['treatments'][1]['drugName']);
    }

    public function test_a_partly_filled_line_without_a_drug_name_is_required(): void
    {
        $result = $this->visitWithTreatments([
            ['drugName' => '', 'dose' => '1 tablet daily'],
        ]);

        $this->assertSame('required', $result['fields']['treatments']);
    }

    public function test_an_overlong_treatment_field_is_too_long(): void
    {
        $result = $this->visitWithTreatments([
            ['drugName' => str_repeat('a', ClinicalValidation::MAX_DRUG_NAME_CHARS + 1)],
        ]);

        $this->assertSame('tooLong', $result['fields']['treatments']);
    }

    public function test_more_than_the_maximum_lines_is_too_many(): void
    {
        $rows = [];
        for ($i = 0; $i < ClinicalValidation::MAX_TREATMENT_LINES + 1; $i++) {
            $rows[] = ['drugName' => 'Drug '.$i];
        }

        $result = $this->visitWithTreatments($rows);

        $this->assertSame('tooMany', $result['fields']['treatments']);
    }
}
