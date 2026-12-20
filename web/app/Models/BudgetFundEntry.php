<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FundEntryKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id', 'cycle_id', 'kind', 'budget_month', 'amount_cents', 'request_id', 'created_by_user_id',
])]
class BudgetFundEntry extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => FundEntryKind::class,
            'budget_month' => 'immutable_date',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BudgetFundCycle::class);
    }
}
