<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id', 'name', 'color', 'icon', 'tag_id', 'fund_id', 'starts_on', 'ends_on', 'limit_cents',
    'finished_at', 'archived_at', 'created_by_user_id', 'updated_by_user_id',
])]
class BudgetEvent extends Model
{
    public const ICONS = [
        'travel' => 'Viaje', 'calendar' => 'Evento', 'users' => 'Reunión', 'home' => 'Casa',
        'car' => 'Excursión', 'gift' => 'Celebración', 'wallet' => 'Cartera', 'target' => 'Objetivo',
    ];

    public const STATES = [
        'planned' => 'Planificado', 'ongoing' => 'En curso', 'finished' => 'Finalizado', 'archived' => 'Archivado',
    ];

    /** El inicio y el fin son fechas locales inclusivas, independientes del mes consultado. */
    public function state(CarbonImmutable $today): string
    {
        $date = $today->toDateString();

        return match (true) {
            (bool) $this->archived_at => 'archived',
            $this->finished_at || $date > $this->ends_on->toDateString() => 'finished',
            $date < $this->starts_on->toDateString() => 'planned',
            default => 'ongoing',
        };
    }

    public function group(CarbonImmutable $today): string
    {
        $state = $this->state($today);

        return in_array($state, ['planned', 'ongoing'], true) ? 'active' : $state;
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'finished_at' => 'immutable_datetime',
            'first_used_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(BudgetFund::class);
    }

    public function limits(): HasMany
    {
        return $this->hasMany(BudgetEventLimit::class, 'event_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(BudgetMovementLink::class, 'event_id');
    }

    public function hasHistory(): bool
    {
        return $this->first_used_at !== null || $this->finished_at !== null || $this->links()->exists();
    }
}
