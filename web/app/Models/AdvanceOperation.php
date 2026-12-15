<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdvanceOperationKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id', 'party_id', 'kind', 'request_id', 'movement_id', 'contribution_id', 'occurred_on',
    'concept', 'amount_cents', 'budget_month', 'category_id', 'subcategory_id', 'created_by_user_id',
    'voided_at', 'voided_by_user_id',
])]
class AdvanceOperation extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => AdvanceOperationKind::class,
            'occurred_on' => 'immutable_date',
            'budget_month' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(AdvanceParty::class, 'party_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    public function contribution(): BelongsTo
    {
        return $this->belongsTo(self::class, 'contribution_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(self::class, 'contribution_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(AdvanceAllocation::class, 'operation_id');
    }

    public function budgetAmountCents(): int
    {
        return $this->voided_at === null && $this->budget_month !== null ? $this->amount_cents : 0;
    }
}
