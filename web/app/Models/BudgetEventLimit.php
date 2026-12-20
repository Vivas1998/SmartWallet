<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id', 'event_id', 'category_id', 'limit_cents',
])]
class BudgetEventLimit extends Model
{
    public function event(): BelongsTo
    {
        return $this->belongsTo(BudgetEvent::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
