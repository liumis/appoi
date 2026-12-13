<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'surname',
        'phone',
        'email',
        'comment',
        'reminder_on',
        'reminder',
        'reminder_doctor_id',
        'birthdate',
        'personal_code',
        'status',
        'accept_sms',
        'accept_email',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'reminder_on' => 'date',
            'status' => CustomerStatus::class,
            'accept_sms' => 'boolean',
            'accept_email' => 'boolean',
        ];
    }

    public function displayName(): string
    {
        return trim($this->name.' '.($this->surname ?? ''));
    }

    /**
     * The patient already chosen stays available, even when archived patients are hidden.
     */
    public function scopeVisibleForChoice(Builder $query, bool $includeArchived, int|string|null $keepId = null): Builder
    {
        if ($includeArchived) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($keepId): void {
            $query->where('status', '!=', CustomerStatus::Archived->value);

            if (filled($keepId)) {
                $query->orWhere($query->qualifyColumn('id'), $keepId);
            }
        });
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function reminderDoctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reminder_doctor_id');
    }
}
