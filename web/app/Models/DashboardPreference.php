<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['project_id', 'user_id', 'blocks', 'indicators'])]
class DashboardPreference extends Model
{
    protected function casts(): array
    {
        return ['blocks' => 'array', 'indicators' => 'array'];
    }
}
