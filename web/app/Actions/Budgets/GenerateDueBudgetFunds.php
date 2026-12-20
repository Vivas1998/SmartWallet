<?php

declare(strict_types=1);

namespace App\Actions\Budgets;

use App\Actions\Audit\RecordProjectAudit;
use App\Models\BudgetFund;
use App\Models\BudgetFundCycle;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class GenerateDueBudgetFunds
{
    private const MONTHS_PER_FUND = 24;

    public function __construct(private BudgetFundLedger $ledger, private RecordProjectAudit $audit) {}

    /** @return array{reserved:int,renewed:int,failed:int} */
    public function handle(bool $recovery = false): array
    {
        $today = CarbonImmutable::today('Europe/Madrid');
        $current = $today->startOfMonth()->toDateString();
        $totals = ['reserved' => 0, 'renewed' => 0, 'failed' => 0];

        $funds = BudgetFund::query()->whereNull('archived_at')
            ->whereHas('project', fn ($query) => $query->whereNull('archived_at'))
            ->whereHas('cycles', fn ($query) => $query->whereNull('closed_at')->where('start_month', '<=', $current)
                ->where(fn ($query) => $query->whereNull('processed_through_month')
                    ->orWhere(fn ($query) => $query->where('processed_through_month', '<', $current)
                        ->where(fn ($query) => $query->where('budget_funds.auto_renew', true)
                            ->orWhereRaw('LAST_DAY(processed_through_month) < due_on')))))
            ->select(['id', 'project_id'])->lazyById(50);

        foreach ($funds as $candidate) {
            try {
                $details = DB::transaction(fn () => $this->process($candidate, $today, $recovery), 3);
                foreach ($details as $detail) {
                    $totals[$detail['kind'] === 'renewal' ? 'renewed' : 'reserved']++;
                }
            } catch (Throwable $exception) {
                // El siguiente minuto se reintenta solo el trabajo sin confirmar.
                report($exception);
                $totals['failed']++;
            }
        }

        return $totals;
    }

    private function process(BudgetFund $candidate, CarbonImmutable $today, bool $recovery): array
    {
        $project = Project::query()->whereNull('archived_at')->lockForUpdate()->find($candidate->project_id);
        $fund = $project?->budgetFunds()->whereNull('archived_at')->lockForUpdate()->find($candidate->id);
        $cycle = $fund?->cycles()->whereNull('closed_at')->latest('start_month')->lockForUpdate()->first();
        if (! $cycle) {
            return [];
        }

        // Las columnas DATE representan fechas de calendario, sin desplazamiento horario.
        $current = CarbonImmutable::parse($today->startOfMonth()->toDateString());
        $through = $cycle->nextMonth()->addMonths(self::MONTHS_PER_FUND - 1)->min($current);
        $delayed = $today->day > 1 && $cycle->created_at?->copy()->setTimezone('Europe/Madrid')->lt($today->startOfMonth());
        $details = [];
        while ($cycle->nextMonth()->lte($through)) {
            array_push($details, ...$this->ledger->reserveThrough($project, $fund, $cycle, $through));
            if (! $fund->auto_renew || ! $fund->interval_months || $cycle->due_on->gte($through)) {
                break;
            }

            $cycle = $this->renew($project, $fund, $cycle);
            $details[] = [
                'kind' => 'renewal', 'date' => $cycle->nextMonth()->toDateString(),
                'due_on' => $cycle->due_on->toDateString(),
            ];
        }

        if ($details && ($recovery || $delayed || $details[0]['date'] < $current->toDateString())) {
            $project->recoveryNotices()->create([
                'generated_count' => count($details),
                'details' => array_map(fn (array $detail) => $detail + [
                    'type' => 'budget_fund', 'fund_id' => $fund->id, 'concept' => $fund->name,
                ], $details),
            ]);
        }

        return $details;
    }

    private function renew(Project $project, BudgetFund $fund, BudgetFundCycle $previous): BudgetFundCycle
    {
        $anchor = $previous->anchor_day ?? $previous->due_on->day;
        $first = $previous->due_on->startOfMonth()->addMonth();
        $resume = $previous->nextMonth();
        // Tras restaurar, saltar los periodos completos que pasaron archivados.
        $skipped = intdiv((int) $first->diffInMonths($resume), $fund->interval_months);
        $start = $first->addMonths($skipped * $fund->interval_months);
        $due = $start->addMonths($fund->interval_months - 1);
        if ($due->year > 9999) {
            throw new RuntimeException('El próximo vencimiento del fondo supera las fechas admitidas.');
        }
        $due = $due->day(min($anchor, $due->daysInMonth));
        $previous->update(['closed_at' => now()]);
        // El saldo no utilizado sigue en su ciclo hasta que se decida cómo asignarlo.
        $cycle = $fund->cycles()->create([
            'project_id' => $project->id, 'start_month' => $start->toDateString(),
            'due_on' => $due->toDateString(), 'anchor_day' => $anchor,
            'processed_through_month' => $resume->gt($start) ? $resume->subMonth()->toDateString() : null,
            'target_cents' => $previous->target_cents, 'monthly_cents' => $previous->monthly_cents, 'opening_cents' => 0,
        ]);
        $this->audit->handle($project, null, 'budget_fund', $fund->id, 'generated',
            ['cycle_id' => $previous->id, 'due_on' => $previous->due_on->toDateString()],
            ['cycle_id' => $cycle->id, 'start_month' => $start->toDateString(), 'due_on' => $due->toDateString(),
                'target_cents' => $cycle->target_cents, 'monthly_cents' => $cycle->monthly_cents, 'opening_cents' => 0]);

        return $cycle;
    }
}
