<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['party_id', 'operation_id', 'advance_id', 'amount_cents'])]
class AdvanceAllocation extends Model
{
    public $timestamps = false;

    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(AdvanceOperation::class, 'operation_id');
    }
}
