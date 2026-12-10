<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A printed prescription form saved to a patient's record, bucketed under the
 * clinical visit it was generated from. The PDF bytes live in `stored_files`
 * (`pdf_key`) and are served through a gated route; they never appear on the
 * public website or in exports, messages or campaigns.
 *
 * @property-read Patient $patient
 * @property-read ClinicalVisit|null $visit
 * @property-read User $prescriber
 */
class PrescriptionForm extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'prescription_forms';

    protected $fillable = [
        'patient_id',
        'visit_id',
        'form_type',
        'pdf_key',
        'prescriber_user_id',
        'prescriber_name',
        'prescriber_qualification',
        'prescriber_registration',
    ];

    public const TYPE_EYE_PRESCRIPTION_CARD = 'eye_prescription_card';

    public const TYPE_PRESCRIPTION_PAPER = 'prescription_paper';

    public const TYPE_SICK_LEAVE = 'sick_leave';

    /** @return list<string> */
    public static function types(): array
    {
        return [self::TYPE_EYE_PRESCRIPTION_CARD, self::TYPE_PRESCRIPTION_PAPER, self::TYPE_SICK_LEAVE];
    }

    protected function casts(): array
    {
        return [];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(ClinicalVisit::class, 'visit_id');
    }

    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescriber_user_id');
    }
}
