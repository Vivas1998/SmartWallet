<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecurrenceFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['source_id', 'target_id', 'authorized_by', 'amount_cents', 'concept', 'frequency', 'start_on', 'anchor_day', 'ends_on', 'next_occurrence_on', 'paused_at'])]
class ProjectTransferSeries extends Model
{
    protected $table = 'project_transfer_series';

    protected function casts(): array
    {
        return [
            'frequency' => RecurrenceFrequency::class,
            'start_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'next_occurrence_on' => 'immutable_date',
            'paused_at' => 'immutable_datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'source_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'target_id');
    }

    public static function forProject(Project $project): Builder
    {
        $accounts = $project->financialAccounts()->select('id');

        return self::query()->where(fn ($q) => $q->whereIn('source_id', $accounts)->orWhereIn('target_id', $accounts));
    }

    public function localAccount(Project $project): FinancialAccount
    {
        return $this->source->project_id === $project->id ? $this->source : $this->target;
    }

    public function otherAccount(Project $project): FinancialAccount
    {
        return $this->source->project_id === $project->id ? $this->target : $this->source;
    }
}
