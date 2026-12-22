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

    protected static function booted(): void
    {
        static::deleting(function (Customer $customer): bool {
            return ! $customer->hasActiveVisits();
        });
    }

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

    /**
     * Every word must match the name, surname or, when allowed, the phone (8xxx and 370xxx are interchangeable).
     */
    public function scopeMatchingSearch(Builder $query, string $search, bool $withPhone = true): Builder
    {
        $words = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            $digits = preg_replace('/\D/', '', $word);
            $phones = [];

            if ($withPhone && strlen($digits) >= 3) {
                $phones[] = $digits;

                if (str_starts_with($digits, '8') && strlen($digits) > 3) {
                    $phones[] = '370'.substr($digits, 1);
                } elseif (str_starts_with($digits, '370') && strlen($digits) > 5) {
                    $phones[] = '8'.substr($digits, 3);
                }
            }

            $query->where(function (Builder $query) use ($word, $phones): void {
                $query->where('name', 'like', '%'.$word.'%')
                    ->orWhere('surname', 'like', '%'.$word.'%');

                foreach ($phones as $phone) {
                    $query->orWhere('phone', 'like', '%'.$phone.'%');
                }
            });
        }

        return $query;
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function hasVisitHistory(): bool
    {
        return $this->visits()->withTrashed()->exists();
    }

    public function hasActiveVisits(): bool
    {
        return $this->visits()->exists();
    }

    public function reminderDoctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reminder_doctor_id');
    }
}
