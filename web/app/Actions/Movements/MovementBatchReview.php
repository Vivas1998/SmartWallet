<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class MovementBatchReview
{
    public function __construct(
        private BulkMovementSelection $selection,
        private PreviewMovementBatch $preview,
    ) {}

    public function build(Project $project, User $actor, array $input): array
    {
        $rows = $this->selection->rows($project, $actor, $input);

        return $this->preview->handle($project, $rows, $this->selection->options($project, $rows), $input);
    }

    /** El navegador devuelve la propuesta autenticada, nunca los valores que se deben escribir. */
    public function seal(Project $project, User $actor, array $input, array $review): ?string
    {
        if (! $review['changed']) {
            return null;
        }

        return Crypt::encryptString(json_encode([
            'purpose' => 'movement-batch',
            'project' => $project->id,
            'actor' => $actor->id,
            'batch' => (string) Str::uuid(),
            'input' => Arr::only($input, ['page_token', 'ids', 'changes']),
            'count' => $review['changed'],
            'fingerprint' => $this->fingerprint($project, $review),
        ], JSON_THROW_ON_ERROR));
    }

    public function open(Project $project, User $actor, string $token): array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            $data = null;
        }

        if (($data['purpose'] ?? null) !== 'movement-batch' || $data['project'] !== $project->id || $data['actor'] !== $actor->id) {
            throw ValidationException::withMessages(['review' => 'Esta revisión no es válida para tu cuenta y proyecto. Vuelve a revisar la selección.']);
        }

        return $data;
    }

    public function fingerprint(Project $project, array $review): string
    {
        $proposals = $review['proposals'];
        // El último evento distingue incluso dos ediciones dentro del mismo segundo.
        $versions = $project->auditLogs()->where('subject_type', 'movement')
            ->whereIn('subject_id', $proposals->pluck('movement.id'))
            ->selectRaw('subject_id, MAX(id) as revision')->groupBy('subject_id')->pluck('revision', 'subject_id');

        $rows = [];
        foreach ($proposals as $row) {
            $movement = $row['movement'];
            $rows[] = [
                $movement->getRawOriginal(), $versions[$movement->id] ?? null,
                $movement->budgetLink?->getRawOriginal(), $movement->budgetLink?->event?->getRawOriginal(),
                $row['event']?->getRawOriginal(), $row['cycle']?->getRawOriginal(), $row['covered'],
                $movement->category->getRawOriginal(), $movement->subcategory?->getRawOriginal(),
                $movement->account->getRawOriginal(), $movement->paidBy?->name,
                $movement->tags->sortBy('id')->map(fn ($tag) => $tag->only('id', 'name', 'archived_at'))->values(),
                $movement->customFieldValues->sortBy('id')->map(fn ($field) => [$field->getRawOriginal(), $field->auditValue()])->values(),
                $row['category']->getRawOriginal(), $row['subcategory']?->getRawOriginal(),
                $row['account']->getRawOriginal(), $row['payer']?->id, $row['payer']?->name,
                $row['tags']->modelKeys(), array_map(fn ($field) => $field?->auditValue(), $row['fields']),
                $row['diff'],
            ];
        }

        return hash('sha256', json_encode([
            $rows, $review['accounts'], $review['budgets'], $review['destinations'], $review['duplicates'],
        ], JSON_THROW_ON_ERROR));
    }
}
