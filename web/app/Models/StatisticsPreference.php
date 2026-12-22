<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['project_id', 'user_id', 'targets', 'fixed_category_ids', 'fixed_recurrence_ids', 'liquid_account_ids'])]
class StatisticsPreference extends Model
{
    protected function casts(): array
    {
        return [
            'targets' => 'array',
            'fixed_category_ids' => 'array',
            'fixed_recurrence_ids' => 'array',
            'liquid_account_ids' => 'array',
        ];
    }
}
