<?php

namespace App\Models;

use App\Enums\CustomerInformed;
use App\Filament\Forms\DentalCertificate;
use App\Filament\Forms\EspbiDiagnosis;
use App\Filament\Forms\EspbiPrescription;
use App\Support\PanelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Visit extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Visit $visit): void {
            if ($doctor = PanelAccess::forcedDoctorId()) {
                $visit->doctor_id = $doctor;
            }

            EspbiDiagnosis::normalize($visit);
            EspbiPrescription::normalize($visit);
            DentalCertificate::normalize($visit);
        });
    }

    public function scopeForCurrentUser(Builder $query): Builder
    {
        if ($doctor = PanelAccess::forcedDoctorId()) {
            $query->where($query->qualifyColumn('doctor_id'), $doctor);
        }

        return $query;
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'author_id',
        'cabinet_id',
        'doctor_id',
        'customer_id',
        'visit_type_id',
        'visit_starts',
        'visit_ends',
        'comment',
        'services_comment',
        'customer_informed',
        'arrived',
        'is_first_visit',
        'accepted',
        'espbi_arrived_at',
        'espbi_encounter_ref',
        'arrival_prepared_at',
        'arrival_help_type',
        'arrival_event_class',
        'arrival_encounter_type',
        'arrival_service_reason',
        'arrival_order_ref',
        'e025_complaint',
        'e025_anamnesis',
        'e025_objective',
        'e025_plan',
        'e025_tests',
        'e025_treatment',
        'e025_recommendations',
        'e025_remarks',
        'diagnosis_code',
        'diagnosis_type',
        'diagnosis_status',
        'diagnosis_verification',
        'diagnosis_severity',
        'diagnosis_date',
        'diagnosis_notes',
        'diagnosis_circumstances',
        'diagnosis_complaint',
        'diagnosis_anamnesis',
        'diagnosis_objective',
        'diagnosis_treatment',
        'diagnosis_recommendations',
        'referral_type',
        'referral_note',
        'referral_complaint',
        'referral_anamnesis',
        'referral_objective',
        'referral_treatment',
        'prescription_type',
        'prescription_product_id',
        'prescription_name',
        'prescription_substance',
        'prescription_strength',
        'prescription_form',
        'prescription_making',
        'prescription_dosage',
        'e025_espbi_id',
        'e025_signed_at',
        'diagnosis_espbi_id',
        'diagnosis_signed_at',
        'referral_espbi_id',
        'referral_signed_at',
        'prescription_espbi_id',
        'prescription_signed_at',
        'dental_issued_on',
        'dental_primary_status',
        'dental_primary_k',
        'dental_primary_p',
        'dental_primary_i',
        'dental_permanent_status',
        'dental_permanent_k',
        'dental_permanent_p',
        'dental_permanent_i',
        'dental_bite',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_starts' => 'datetime',
            'visit_ends' => 'datetime',
            'customer_informed' => CustomerInformed::class,
            'arrived' => 'boolean',
            'is_first_visit' => 'boolean',
            'accepted' => 'boolean',
            'espbi_arrived_at' => 'datetime',
            'arrival_prepared_at' => 'datetime',
            'diagnosis_date' => 'date',
            'e025_signed_at' => 'datetime',
            'diagnosis_signed_at' => 'datetime',
            'referral_signed_at' => 'datetime',
            'prescription_signed_at' => 'datetime',
            'dental_issued_on' => 'date',
            'dental_primary_k' => 'integer',
            'dental_primary_p' => 'integer',
            'dental_primary_i' => 'integer',
            'dental_permanent_k' => 'integer',
            'dental_permanent_p' => 'integer',
            'dental_permanent_i' => 'integer',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cabinet_id')->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function visitType(): BelongsTo
    {
        return $this->belongsTo(VisitType::class);
    }

    public function doctorUsesEspbi(): bool
    {
        $this->loadMissing('doctor');

        return $this->doctor?->usesEspbi() === true;
    }

    public function services(): HasMany
    {
        return $this->hasMany(VisitService::class)->orderBy('position');
    }

    public function summary(): string
    {
        $this->loadMissing(['customer', 'doctor', 'cabinet', 'visitType']);

        $start = $this->visit_starts?->timezone(config('app.timezone'));
        $end = $this->visit_ends?->timezone(config('app.timezone'));
        $when = null;

        if ($start) {
            $when = $start->format('Y-m-d H:i');

            if ($end) {
                $when .= '–'.$end->format($end->isSameDay($start) ? 'H:i' : 'Y-m-d H:i');
            }
        }

        $phone = PanelAccess::seesPhones() ? trim((string) $this->customer?->phone) : '';

        return implode(' · ', array_filter([
            $when,
            $this->cabinet?->listedName(),
            $this->doctor?->listedName(),
            $this->visitType?->name,
            $phone !== '' ? $phone : null,
            $this->customer_informed?->getLabel(),
        ]));
    }
}
