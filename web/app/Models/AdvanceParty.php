<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'name', 'created_by_user_id', 'archived_at'])]
class AdvanceParty extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(Advance::class, 'party_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(AdvanceOperation::class, 'party_id');
    }

    /** @return array{name: string, archived_at: ?string} */
    public function auditSnapshot(): array
    {
        return ['name' => $this->name, 'archived_at' => $this->archived_at?->toIso8601String()];
    }
}
