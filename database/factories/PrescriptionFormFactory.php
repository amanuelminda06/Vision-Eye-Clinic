<?php

namespace Database\Factories;

use App\Models\PrescriptionForm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrescriptionForm>
 */
class PrescriptionFormFactory extends Factory
{
    protected $model = PrescriptionForm::class;

    public function definition(): array
    {
        return [
            'form_type' => fake()->randomElement(PrescriptionForm::types()),
            'pdf_key' => 'prescription-form-'.fake()->uuid().'.pdf',
            'prescriber_name' => fake()->name(),
            'prescriber_qualification' => fake()->randomElement(['Ophthalmologist', 'Optometrist']),
            'prescriber_registration' => fake()->optional()->numerify('REG####'),
        ];
    }
}
