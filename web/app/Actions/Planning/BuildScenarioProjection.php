<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Enums\FinancialAccountType;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class BuildScenarioProjection
{
    public function __construct(
        private PersonalPlanning $planning,
        private SimulationBaseline $baseline,
        private ScenarioLoans $loans,
        private ProjectionTimeline $timeline,
    ) {}

    /** Previsualiza la definición validada sin tener que guardarla. */
    public function preview(Project $project, User $viewer, array $input): array
    {
        return DB::transaction(function () use ($project, $viewer, $input) {
            Gate::forUser($viewer)->authorize('view', $project);

            $definition = ScenarioDefinition::validated($project, $input);

            return $this->calculate($project, $viewer, [$definition])->first();
        });
    }

    /** @return Collection<int, array> Escenarios propios en el orden solicitado, indexados por su id. */
    public function handle(Project $project, User $viewer, array $ids): Collection
    {
        return DB::transaction(function () use ($project, $viewer, $ids) {
            $definitions = [];
            foreach ($this->planning->forComparison($project, $viewer, $ids) as $scenario) {
                $definitions[$scenario->id] = [
                    'start_month' => $scenario->start_month->toDateString(),
                    ...$scenario->only(['name', 'duration_months', 'reference', 'changes']),
                ];
            }

            return $this->calculate($project, $viewer, $definitions);
        });
    }

    /** Reutilizar lecturas únicamente dentro de la misma comparación, proyecto y transacción. */
    private function calculate(Project $project, User $viewer, array $definitions): Collection
    {
        $baselines = $openings = [];
        $results = collect();
        foreach ($definitions as $key => $scenario) {
            $month = $scenario['start_month'];
            $start = CarbonImmutable::parse($month, $project->timezone);
            $source = $scenario['reference'];
            $id = json_encode([$month, $source], JSON_THROW_ON_ERROR);
            $baselines[$id] ??= $this->baseline->handle($project, $viewer, $start, $source);
            $openings[$month] ??= $this->opening($project, $start);
            $results->put($key, $this->project($project, $scenario, $start, $baselines[$id], $openings[$month]));
        }

        return $results;
    }

    private function project(Project $project, array $scenario, CarbonImmutable $start, array $baseline, array $opening): array
    {
        $duration = $scenario['duration_months'];
        $end = $start->addMonths($duration)->subDay();
        $result = compact('scenario', 'baseline', 'opening');
        $empty = ['months' => [], 'years' => [], 'total' => null, 'loans' => []];
        if ($baseline['monthly'] === null) {
            return $result + $empty + ['status' => 'no_history', 'warnings' => [['code' => 'no_history']]];
        }

        $credit = $this->loans->calculate($project, $scenario['changes'], $end);
        if (! $credit['valid']) {
            return $result + $empty + ['status' => 'review_loans', 'warnings' => $credit['warnings']];
        }
        $projection = $this->timeline->calculate(
            $start, $duration, $baseline['monthly'], $opening['amount_cents'], $scenario['changes'], $credit['events'],
        );

        $warnings = [];
        if ($baseline['missing_months']) {
            $warnings[] = ['code' => 'partial_history', 'months' => $baseline['missing_months']];
        }
        if ($opening['amount_cents'] === null) {
            $warnings[] = ['code' => 'unknown_opening'];
        }

        return [
            ...$result,
            ...$projection,
            'status' => 'ready',
            'loans' => $credit['loans'],
            'warnings' => [...$warnings, ...$credit['warnings'], ...$projection['warnings']],
        ];
    }

    /** Saldo al abrir el primer mes o último saldo conocido si el escenario empieza en el futuro. */
    private function opening(Project $project, CarbonImmutable $start): array
    {
        $today = CarbonImmutable::today($start->timezone);
        $cutoff = $start->min($today);
        $through = $start->subDay()->min($today)->toDateString();
        $accounts = $project->financialAccounts()
            ->whereIn('type', [FinancialAccountType::Checking, FinancialAccountType::Cash, FinancialAccountType::Savings])
            ->where('initial_balance_date', '<=', $cutoff->toDateString())
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('archived_at', '>=', $start->min($today->addDay())->utc()))
            ->get(['id', 'initial_balance_cents']);
        if ($accounts->isEmpty()) {
            return ['through' => $through, 'amount_cents' => null];
        }

        $entries = DB::table('account_entries as e')
            ->join('movements as m', 'm.id', '=', 'e.movement_id')
            ->where('e.project_id', $project->id)->where('m.project_id', $project->id)->whereNull('m.trashed_at')
            ->whereIn('e.financial_account_id', $accounts->modelKeys())->where('e.occurred_on', '<=', $through)
            ->sum('e.signed_amount_cents');
        $amount = $accounts->sum('initial_balance_cents') + (int) $entries;
        if (! is_int($amount) || (string) (int) $entries !== (string) $entries) {
            throw ValidationException::withMessages(['reference' => 'El saldo inicial supera la capacidad del simulador.']);
        }

        return ['through' => $through, 'amount_cents' => $amount];
    }
}
