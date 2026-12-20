<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id', 'movement_id', 'cycle_id', 'covered_cents', 'event_id', 'created_by_user_id',
])]
class BudgetMovementLink extends Model
{
    protected static function booted(): void
    {
        // La marca sobrevive a desvincular el gasto o purgarlo al vencer la papelera.
        static::saved(function (BudgetMovementLink $link): void {
            if ($link->event_id) {
                $link->event()->whereNull('first_used_at')->update(['first_used_at' => now()]);
            }
            if ($link->cycle_id) {
                BudgetFund::query()->where('project_id', $link->project_id)->whereNull('first_used_at')
                    ->whereHas('cycles', fn ($query) => $query->whereKey($link->cycle_id))
                    ->update(['first_used_at' => now()]);
            }
        });
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BudgetFundCycle::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(BudgetEvent::class);
    }
}
