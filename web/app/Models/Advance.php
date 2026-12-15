<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'party_id', 'movement_id', 'amount_cents', 'created_by_user_id'])]
class Advance extends Model
{
    public function editKey(): string
    {
        return implode(':', [$this->id, $this->party_id, $this->amount_cents]);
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

    public function allocations(): HasMany
    {
        return $this->hasMany(AdvanceAllocation::class);
    }

    public function activeAllocations(): HasMany
    {
        return $this->allocations()->whereHas('operation', fn ($query) => $query->whereNull('voided_at'));
    }
}
