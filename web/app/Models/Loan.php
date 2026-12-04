<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['mortgage' => 'Hipoteca', 'personal' => 'Préstamo personal', 'car' => 'Vehículo', 'purchase' => 'Compra a plazos', 'family' => 'Préstamo familiar', 'other' => 'Otro'];

    public const ICONS = ['home' => '⌂', 'car' => '🚗', 'bag' => '🛍', 'family' => '👥', 'bank' => '🏦', 'other' => '◆'];

    public const MODES = ['full' => 'Cuota completa', 'cost' => 'Solo intereses y comisiones', 'none' => 'Excluir del presupuesto'];

    public const PAYMENT_TYPES = ['instalment' => 'Cuota', 'extra' => 'Amortización anticipada', 'history' => 'Cuota histórica', 'funding' => 'Capital recibido'];

    public const ACCOUNT_TYPES = ['checking', 'savings', 'cash'];

    protected function casts(): array
    {
        return ['started_on' => 'immutable_date', 'next_on' => 'immutable_date', 'automatic' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Movement::class)->whereNull('trashed_at');
    }

    public function budgetAmount(int $capital, int $cost): int
    {
        return match ($this->budget_mode) {
            'full' => $capital + $cost,
            'cost' => $cost,
            'none' => 0,
        };
    }

    public function fee(int $capital): int
    {
        return $this->fixed_fee_cents + intdiv($capital * $this->fee_milli + 50000, 100000);
    }

    public function scheduleState(): array
    {
        return ['remaining_cents' => $this->remaining_cents, 'months' => $this->months,
            'instalment_cents' => $this->instalment_cents, 'next_on' => $this->next_on?->toDateString(),
            'anchor_day' => $this->anchor_day, 'rate_milli' => $this->rate_milli];
    }

    public function progress(): float
    {
        return round(100 * (1 - $this->remaining_cents / $this->original_cents), 2);
    }
}
