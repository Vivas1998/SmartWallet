<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'project_id', 'name', 'color', 'icon', 'category_id', 'subcategory_id', 'interval_months', 'auto_renew',
    'archived_at', 'created_by_user_id', 'updated_by_user_id',
])]
class BudgetFund extends Model
{
    public const ICONS = [
        'wallet' => 'Cartera', 'car' => 'Coche', 'home' => 'Casa', 'travel' => 'Viaje',
        'shield' => 'Seguro', 'calendar' => 'Calendario', 'bank' => 'Impuestos', 'target' => 'Objetivo',
    ];

    public const INTERVALS = [1 => 'Mensual', 3 => 'Trimestral', 6 => 'Semestral', 12 => 'Anual'];

    public function frequencyLabel(): string
    {
        return $this->interval_months
            ? (self::INTERVALS[$this->interval_months] ?? 'Cada '.$this->interval_months.' meses')
            : 'Pago único';
    }

    protected function casts(): array
    {
        return [
            'auto_renew' => 'boolean',
            'first_used_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(BudgetFundCycle::class, 'fund_id');
    }

    public function latestCycle(): HasOne
    {
        return $this->hasOne(BudgetFundCycle::class, 'fund_id')->ofMany('start_month', 'max');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BudgetEvent::class, 'fund_id');
    }

    public function usedCycles(): HasMany
    {
        return $this->cycles()->where(fn ($query) => $query->where('opening_cents', '>', 0)
            ->orWhereNotNull('closed_at')->orWhereHas('entries')->orWhereHas('links'));
    }

    public function hasHistory(): bool
    {
        return $this->first_used_at !== null || $this->usedCycles()->exists();
    }
}
