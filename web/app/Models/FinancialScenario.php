<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'start_month', 'duration_months', 'reference', 'changes'])]
class FinancialScenario extends Model
{
    protected function casts(): array
    {
        return [
            'start_month' => 'immutable_date',
            'duration_months' => 'integer',
            'reference' => 'array',
            'changes' => 'array',
        ];
    }
}
