<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Program extends Model
{
    public const TYPES = [
        'culte' => 'Culte', 'veillee' => 'Veillée', 'jeune' => 'Jeûne', 'priere' => 'Réunion de prière', 'repetition' => 'Répétition',
        'conference' => 'Conférence', 'mariage' => 'Mariage', 'autre' => 'Autre',
    ];

    public const RECURRENCES = ['none' => 'Une seule fois', 'weekly' => 'Chaque semaine', 'monthly' => 'Chaque mois'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'recurrence_until' => 'date:Y-m-d', 'excluded_dates' => 'array', 'reminder_minutes' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Dates de début réelles entre deux instants, répétitions comprises.
     *
     * @return list<CarbonImmutable>
     */
    public function occurrences(CarbonInterface $from, CarbonInterface $to): array
    {
        $start = CarbonImmutable::parse($this->starts_at);
        $last = $this->recurrence_until ? min($to, $this->recurrence_until->copy()->endOfDay()) : $to;

        if ($this->recurrence === 'none') {
            return $start >= $from && $start <= $to ? [$start] : [];
        }

        // On saute directement près de la période demandée.
        $weekly = $this->recurrence === 'weekly';
        $step = $from > $start ? max(0, (int) ($weekly ? $start->diffInWeeks($from) : $start->diffInMonths($from)) - 1) : 0;
        $dates = [];
        while (true) {
            $date = $weekly ? $start->addWeeks($step) : $start->addMonthsNoOverflow($step);
            $step++;
            if ($date > $last) {
                return $dates;
            }
            if ($date >= $from && ! in_array($date->toDateString(), $this->excluded_dates ?? [], true)) {
                $dates[] = $date;
            }
        }
    }
}
