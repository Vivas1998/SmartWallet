<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id', 'fund_id', 'start_month', 'due_on', 'target_cents', 'opening_cents', 'monthly_cents',
    'closed_at', 'processed_through_month', 'anchor_day',
])]
class BudgetFundCycle extends Model
{
    protected function casts(): array
    {
        return [
            'start_month' => 'immutable_date',
            'due_on' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
            'processed_through_month' => 'immutable_date',
        ];
    }

    /** El inicio es una fecha de calendario en la zona del proyecto. */
    public function hasStartedOn(CarbonImmutable $date): bool
    {
        return $this->start_month->toDateString() <= $date->toDateString();
    }

    public function nextMonth(): CarbonImmutable
    {
        $next = $this->processed_through_month?->addMonth();

        return $next && $next->gt($this->start_month) ? $next : $this->start_month;
    }

    /** Un fondo sin renovación admite el pago real después de su vencimiento. */
    public function lastPaymentMonth(): ?string
    {
        return $this->closed_at || $this->fund->auto_renew ? $this->due_on->format('Y-m') : null;
    }

    public function hasActivity(): bool
    {
        return $this->entries()->exists() || $this->links()->exists();
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(BudgetFund::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BudgetFundEntry::class, 'cycle_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(BudgetMovementLink::class, 'cycle_id');
    }
}
