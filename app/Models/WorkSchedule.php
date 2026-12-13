<?php

namespace App\Models;

use App\Enums\ScheduleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class WorkSchedule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'type',
        'week_day',
        'time_start',
        'time_end',
        'starts_at',
        'ends_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ScheduleType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function place(Carbon $start, Carbon $end): void
    {
        $this->fill([
            'week_day' => $start->isoWeekday(),
            'time_start' => $start->format('H:i'),
            'time_end' => $end->format('H:i'),
            'starts_at' => $start,
            'ends_at' => $end,
        ]);
    }
}
