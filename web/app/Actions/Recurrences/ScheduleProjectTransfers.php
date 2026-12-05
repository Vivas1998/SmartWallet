<?php

declare(strict_types=1);

namespace App\Actions\Recurrences;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\ProjectTransfers;
use App\Models\Project;
use App\Models\ProjectTransferSeries;
use App\Models\User;
use App\Services\Recurrences\RecurrenceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScheduleProjectTransfers
{
    public function __construct(
        private readonly ProjectTransfers $ledger,
        private readonly RecordProjectAudit $audit,
        private readonly RecurrenceSchedule $schedule,
    ) {}

    public function create(Project $project, User $actor, array $data): int
    {
        return DB::transaction(function () use ($project, $actor, $data): int {
            [$from, $to] = $this->ledger->accounts((int) $data['source_id'], (int) $data['target_id']);
            $repeat = ! empty($data['frequency']);
            abort_unless($from->project_id === $project->id && $this->ledger->allowed($actor, $from, $to, $repeat), 403);
            $date = $data['start_on'];
            if (! $this->ledger->usable($from, $to, $date)) {
                throw ValidationException::withMessages(['start_on' => 'Ambas cuentas deben estar activas, tener la misma moneda y disponer de saldo inicial en esa fecha. Las tarjetas solo pueden recibir dinero.']);
            }
            if (! $repeat) {
                $this->ledger->post($from, $to, $actor, $date, $data);

                return 1;
            }

            $series = ProjectTransferSeries::create([
                'source_id' => $from->id, 'target_id' => $to->id, 'authorized_by' => $actor->id,
                'amount_cents' => $data['amount_cents'], 'concept' => $data['concept'],
                'frequency' => $data['frequency'], 'start_on' => $date, 'anchor_day' => (int) substr($date, 8),
                'next_occurrence_on' => $date, 'ends_on' => $data['ends_on'] ?? null,
            ]);
            $this->auditSeries($series, $actor, 'created');

            return count($this->generate($series->id, CarbonImmutable::today('Europe/Madrid'))[$project->id] ?? []);
        }, 3);
    }

    public function change(Project $project, int $id, User $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($project, $id, $actor, $action, $data): void {
            $series = ProjectTransferSeries::forProject($project)->lockForUpdate()->findOrFail($id);
            [$from, $to] = $this->ledger->accounts($series->source_id, $series->target_id);
            abort_unless($series->next_occurrence_on, 409);
            $before = $this->snapshot($series);
            if ($action === 'pause') {
                // A local owner can stop future postings even after losing access to the other project.
                abort_unless($actor->can('manageRecurrences', $project) || $this->ledger->allowed($actor, $from, $to, true), 403);
                $series->update(['paused_at' => now()]);
            } else {
                abort_unless($this->ledger->allowed($actor, $from, $to, true), 403);
                if ($action === 'resume') {
                    abort_unless($series->paused_at, 409);
                    $today = CarbonImmutable::today('Europe/Madrid');
                    while ($series->next_occurrence_on && $series->next_occurrence_on->toDateString() < $today->toDateString()) {
                        $this->advance($series);
                    }
                    if ($series->next_occurrence_on && ! $this->ledger->usable($from, $to, $series->next_occurrence_on->toDateString())) {
                        throw ValidationException::withMessages(['series' => 'Revisa las cuentas antes de reanudar la serie.']);
                    }
                    $series->update(['paused_at' => null, 'authorized_by' => $actor->id]);
                } else {
                    $series->update(['concept' => $data['concept'], 'amount_cents' => $data['amount_cents'], 'authorized_by' => $actor->id]);
                }
            }
            $this->auditSeries($series, $actor, match ($action) {
                'pause' => 'paused', 'resume' => 'resumed', 'update' => 'updated',
            }, $before);
            if ($action === 'resume') {
                $this->generate($id, CarbonImmutable::today('Europe/Madrid'));
            }
        }, 3);
    }

    /** @return array<int, list<array{concept:string,date:string,amount_cents:int}>> */
    public function generate(int $id, CarbonImmutable $through): array
    {
        return DB::transaction(function () use ($id, $through): array {
            $series = ProjectTransferSeries::lockForUpdate()->find($id);
            if (! $series || $series->paused_at || ! $series->next_occurrence_on || $series->next_occurrence_on->toDateString() > $through->toDateString()) {
                return [];
            }
            [$from, $to] = $this->ledger->accounts($series->source_id, $series->target_id);
            $actor = User::findOrFail($series->authorized_by);
            if (! $this->ledger->allowed($actor, $from, $to, true) || ! $this->ledger->usable($from, $to, $series->next_occurrence_on->toDateString())) {
                $before = $this->snapshot($series);
                $series->update(['paused_at' => now()]);
                $this->auditSeries($series, null, 'generation_paused', $before);

                return [];
            }
            $details = [];
            while ($series->next_occurrence_on && $series->next_occurrence_on->toDateString() <= $through->toDateString()) {
                $date = $series->next_occurrence_on->toDateString();
                $this->ledger->post($from, $to, $actor, $date, $series->only(['concept', 'amount_cents']), $id);
                foreach ([$from, $to] as $account) {
                    $details[$account->project_id][] = ['concept' => $series->concept, 'date' => $date, 'amount_cents' => $series->amount_cents];
                }
                $this->advance($series);
            }
            $series->save();

            return $details;
        }, 3);
    }

    private function advance(ProjectTransferSeries $series): void
    {
        $next = $this->schedule->nextDate($series, $series->next_occurrence_on);
        $series->next_occurrence_on = $series->ends_on && $next->toDateString() > $series->ends_on->toDateString() ? null : $next;
    }

    private function snapshot(ProjectTransferSeries $series): array
    {
        return $series->only(['concept', 'amount_cents', 'frequency', 'start_on', 'ends_on', 'next_occurrence_on', 'paused_at', 'authorized_by']);
    }

    private function auditSeries(ProjectTransferSeries $series, ?User $actor, string $action, ?array $before = null): void
    {
        foreach ([$series->source, $series->target] as $account) {
            $local = ['financial_account_id' => $account->id, 'transfer_side' => $account->id === $series->source_id ? 'sent' : 'received'];
            $this->audit->handle($account->project, $actor, 'transfer_series', $series->id, $action,
                $before === null ? null : $before + $local, $this->snapshot($series) + $local);
        }
    }
}
