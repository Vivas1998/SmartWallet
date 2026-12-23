<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Budgets\AdvancedBudgetBalances;
use App\Actions\Budgets\BuildMonthlyClosure;
use App\Actions\Movements\BuildMovementBalances;
use App\Actions\Movements\BulkMovementSelection;
use App\Actions\Movements\ConfirmMovementBatch;
use App\Actions\Movements\MovementBatchReview;
use App\Actions\Planning\BuildDashboardCards;
use App\Actions\Planning\BuildScenarioProjection;
use App\Actions\Planning\DashboardLayout;
use App\Actions\Planning\PersonalPlanning;
use App\Actions\Projects\CreateProject;
use App\Actions\Reports\BuildFinancialReport;
use App\Actions\Reports\BuildNetWorth;
use App\Actions\Reports\BuildNetWorthEvolution;
use App\Actions\Reports\BuildProjectMonthSummary;
use App\Actions\Reports\Statistics\AnalyzeSpending;
use App\Actions\Reports\Statistics\BuildIndicatorTimeline;
use App\Actions\Reports\Statistics\BuildMoneyFlow;
use App\Actions\Reports\Statistics\BuildPeriodComparison;
use App\Actions\Reports\Statistics\BuildReportDetail;
use App\Actions\Reports\Statistics\ComparisonPeriods;
use App\Actions\Reports\Statistics\StatisticsMonth;
use App\Enums\CategoryType;
use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\FinancialAccount;
use App\Models\Movement;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

final class BenchmarkProjectScale extends Command
{
    protected $signature = 'smartwallet:benchmark-scale
        {--movements=100000 : Número de movimientos que se generarán, entre 1.000 y 100.000}';

    protected $description = 'Genera y mide un proyecto representativo únicamente en la base aislada de pruebas';

    /** @var list<array{label: string, elapsed_ms: float, database_ms: float, slowest_ms: float, queries: int, budget_ms: int, passed: bool}> */
    private array $results = [];

    public function handle(CreateProject $createProject, BuildFinancialReport $reports, BuildProjectMonthSummary $monthlySummary): int
    {
        $database = (string) DB::scalar('SELECT DATABASE()');
        if (! app()->environment('testing') || ! str_ends_with($database, '_test')) {
            $this->error('Medición cancelada: solo puede ejecutarse en testing y sobre una base terminada en _test.');

            return self::FAILURE;
        }

        $movementCount = (int) $this->option('movements');
        if ($movementCount < 1000 || $movementCount > 100000) {
            $this->error('El número de movimientos debe estar entre 1.000 y 100.000.');

            return self::FAILURE;
        }

        if (DB::table('users')->exists()) {
            $this->error('La base de medición debe estar vacía. Ejecuta migrate:fresh antes del banco de pruebas.');

            return self::FAILURE;
        }

        $this->info("Preparando un proyecto con {$movementCount} movimientos...");
        [$project, $accountIds, $categoryId, $tagId] = $this->createDataset($createProject, $movementCount);
        $month = CarbonImmutable::now('Europe/Madrid')->startOfMonth();
        $year = $month->year;

        $scenario = $this->prepareBudgetLinks($project, $month);
        DB::statement('ANALYZE TABLE budget_movement_links');
        DB::statement('ANALYZE TABLE movements');
        DB::statement('ANALYZE TABLE account_entries');
        DB::statement('ANALYZE TABLE movement_tag');

        Paginator::currentPageResolver(static fn (): int => 1);

        $this->measure('Panel mensual', 1000, function () use ($project, $month, $monthlySummary): void {
            $monthlySummary->handle($project, $month);
            $project->movements()->whereNull('trashed_at')->latest('occurred_on')->latest('id')->limit(6)->get();
        });

        $this->measure('Listado mensual paginado', 1200, function () use ($project, $month): void {
            $page = $project->movements()
                ->with(['category', 'subcategory', 'account', 'destinationAccount', 'paidBy', 'originalMovement.budgetLink.event', 'originalMovement.budgetLink.cycle.fund',
                    'budgetLink.event', 'budgetLink.cycle.fund', 'tags'])
                ->withSum(['refunds as refunded_cents' => fn ($query) => $query->whereNull('trashed_at')], 'amount_cents')
                ->whereNull('trashed_at')
                ->whereBetween('occurred_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
                ->latest('occurred_on')->latest('id')->paginate(30);
            app(BuildMovementBalances::class)->handle($project, $page->getCollection());
        });

        $this->measure('Listado filtrado por categoría', 1200, function () use ($project, $month, $categoryId): void {
            $project->movements()
                ->whereNull('trashed_at')
                ->whereBetween('occurred_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
                ->where('category_id', $categoryId)
                ->latest('occurred_on')->latest('id')->paginate(30);
        });

        $this->measure('Listado filtrado por etiqueta', 1500, function () use ($project, $month, $tagId): void {
            $project->movements()
                ->whereNull('trashed_at')
                ->whereBetween('occurred_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
                ->whereHas('tags', fn ($tags) => $tags->whereKey($tagId))
                ->latest('occurred_on')->latest('id')->paginate(30);
        });

        $this->measure('Informe anual', 2500, fn () => $reports->year($project, $year));

        $this->measure('Comparación de cinco años', 8000, function () use ($project, $reports, $year): void {
            foreach (range(0, 4) as $offset) {
                $reports->year($project, $year - $offset, [], true, false);
            }
        });

        $this->measure('Saldos de cuentas', 1200, function () use ($project): void {
            $project->financialAccounts()
                ->withSum(['entries as entries_total' => fn ($query) => $query->whereDate('occurred_on', '<=', now('Europe/Madrid')->toDateString())], 'signed_amount_cents')
                ->get();
        });

        if (! $this->measureBudgets($project, $month, $reports, $scenario)) {
            $this->error('Los gastos del evento, la cobertura o el consumo anual no coinciden con los datos de prueba.');

            return self::FAILURE;
        }

        if (! $this->measureStatistics($project, $month->subMonth())) {
            $this->error('Los informes de estadísticas no concuerdan con los gastos o los saldos del proyecto de prueba.');

            return self::FAILURE;
        }

        if (! $this->measurePlanning($project, CarbonImmutable::today($project->timezone))) {
            $this->error('El resumen, los cierres de patrimonio o los escenarios no coinciden con los datos de prueba.');

            return self::FAILURE;
        }

        $exported = 0;
        $this->measure('Recorrido para CSV completo', 30000, function () use ($project, &$exported): void {
            Movement::query()
                ->where('project_id', $project->id)
                ->whereNull('trashed_at')
                ->withBudgetDetails()
                ->with(['account', 'destinationAccount', 'paidBy', 'category', 'subcategory', 'tags', 'customFieldValues.definition'])
                ->orderBy('id')
                ->chunkById(500, function ($movements) use (&$exported): void {
                    foreach ($movements as $movement) {
                        $movement->budgetDetails();
                        $exported++;
                    }
                });
        }, warm: false);

        if ($exported !== $movementCount) {
            $this->error("El recorrido CSV procesó {$exported} movimientos de {$movementCount}.");

            return self::FAILURE;
        }

        if (! $this->measureBatch($project, $accountIds[0], $accountIds[1])) {
            $this->error('La revisión, los saldos o la auditoría del lote no coinciden con los resultados esperados.');

            return self::FAILURE;
        }

        $this->table(
            ['Operación', 'Tiempo', 'SQL', 'Más lenta', 'Consultas', 'Objetivo', 'Resultado'],
            array_map(static fn (array $result): array => [
                $result['label'],
                number_format($result['elapsed_ms'], 1, ',', '.').' ms',
                number_format($result['database_ms'], 1, ',', '.').' ms',
                number_format($result['slowest_ms'], 1, ',', '.').' ms',
                $result['queries'],
                '<= '.number_format($result['budget_ms'], 0, ',', '.').' ms',
                $result['passed'] ? 'OK' : 'LENTO',
            ], $this->results),
        );

        $this->newLine();
        $plan = DB::selectOne(
            'EXPLAIN SELECT id FROM movements WHERE project_id = ? AND trashed_at IS NULL AND occurred_on BETWEEN ? AND ? ORDER BY occurred_on DESC, id DESC LIMIT 30',
            [$project->id, $month->toDateString(), $month->endOfMonth()->toDateString()],
        );
        $this->line('Índice del listado mensual: '.($plan->key ?? 'ninguno').' · filas estimadas: '.($plan->rows ?? '?'));
        $this->line('Cuentas comprobadas: '.implode(', ', $accountIds));
        $this->line('Base utilizada: '.$database);

        if (collect($this->results)->contains(fn (array $result): bool => ! $result['passed'])) {
            $this->error('Alguna operación ha superado el objetivo máximo definido.');

            return self::FAILURE;
        }

        $this->info('Banco de escala completado correctamente.');

        return self::SUCCESS;
    }

    /**
     * @return array{Project, list<int>, int, int}
     */
    private function createDataset(CreateProject $createProject, int $movementCount): array
    {
        $user = User::create([
            'name' => 'Usuario de rendimiento',
            'email' => 'rendimiento@smartwallet.test',
            'password' => 'contraseña de rendimiento local',
        ]);
        $today = CarbonImmutable::now('Europe/Madrid')->startOfDay();
        $project = $createProject->handle($user, [
            'name' => 'Proyecto de rendimiento',
            'description' => 'Datos temporales para validar la escala de SmartWallet.',
            'color' => '#147d68',
            'icon' => 'home',
            'account_name' => 'Cuenta principal',
            'account_type' => FinancialAccountType::Checking->value,
            'initial_balance' => '10000,00',
            'initial_balance_date' => $today->subYears(5)->startOfYear()->toDateString(),
            'monthly_budget' => '2500,00',
        ]);

        $checking = $project->financialAccounts()->firstOrFail();
        $savings = FinancialAccount::create([
            'project_id' => $project->id,
            'name' => 'Ahorro',
            'type' => FinancialAccountType::Savings,
            'initial_balance_cents' => 0,
            'initial_balance_date' => $today->subYears(5)->startOfYear(),
            'color' => '#315f87',
            'icon' => 'wallet',
            'position' => 1,
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);
        $investment = FinancialAccount::create([
            'project_id' => $project->id,
            'name' => 'Inversión externa',
            'type' => FinancialAccountType::ExternalInvestment,
            'initial_balance_cents' => 0,
            'initial_balance_date' => $today->subYears(5)->startOfYear(),
            'color' => '#8f6b32',
            'icon' => 'chart',
            'position' => 2,
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);
        $tag = Tag::create([
            'project_id' => $project->id,
            'name' => 'Habitual',
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);

        $expenseCategories = $project->categories()
            ->where('type', CategoryType::Expense->value)
            ->whereNull('parent_id')
            ->with('children')
            ->orderBy('id')
            ->limit(12)
            ->get();
        $incomeCategories = $project->categories()
            ->where('type', CategoryType::Income->value)
            ->whereNull('parent_id')
            ->with('children')
            ->orderBy('id')
            ->limit(4)
            ->get();
        $start = $today->subYears(4)->startOfYear();
        $dayCount = (int) $start->diffInDays($today) + 1;
        // La prueba corta también necesita operaciones este mes para medir los filtros y saldos.
        $dates = collect(range(0, $dayCount - 1))->map(fn (int $offset): string => $today->subDays($offset)->toDateString())->all();
        $nextMovementId = ((int) DB::table('movements')->max('id')) + 1;
        $timestamp = now()->toDateTimeString();

        $this->output->progressStart($movementCount);
        foreach (range(0, (int) ceil($movementCount / 1000) - 1) as $chunkNumber) {
            $offset = $chunkNumber * 1000;
            $size = min(1000, $movementCount - $offset);
            $movements = [];
            $entries = [];
            $movementTags = [];

            for ($chunkOffset = 0; $chunkOffset < $size; $chunkOffset++) {
                $index = $offset + $chunkOffset;
                $movementId = $nextMovementId + $index;
                $bucket = $index % 100;
                $amountCents = 100 + (($index * 37) % 50000);
                $occurredOn = $dates[$index % $dayCount];
                $type = match (true) {
                    $bucket < 70 => MovementType::Expense,
                    $bucket < 88 => MovementType::Income,
                    $bucket < 96 => MovementType::Transfer,
                    default => MovementType::InvestmentContribution,
                };
                $category = $type === MovementType::Expense
                    ? $expenseCategories[$index % $expenseCategories->count()]
                    : ($type === MovementType::Income ? $incomeCategories[$index % $incomeCategories->count()] : null);
                $subcategory = $category?->children->first();
                $destinationId = match ($type) {
                    MovementType::Transfer => $savings->id,
                    MovementType::InvestmentContribution => $investment->id,
                    default => null,
                };

                $movements[] = [
                    'id' => $movementId,
                    'project_id' => $project->id,
                    'type' => $type->value,
                    'amount_cents' => $amountCents,
                    'occurred_on' => $occurredOn,
                    'concept' => $type === MovementType::Expense && $index % 5 === 0 ? 'Compra de supermercado' : 'Movimiento de escala '.($index + 1),
                    'category_id' => $category?->id,
                    'subcategory_id' => $subcategory?->id,
                    'financial_account_id' => $checking->id,
                    'destination_account_id' => $destinationId,
                    'paid_by_user_id' => in_array($type, [MovementType::Expense, MovementType::Income], true) ? $user->id : null,
                    'original_movement_id' => null,
                    'notes' => null,
                    'recurrence_template_id' => null,
                    'recurrence_occurrence_id' => null,
                    'generated_automatically_at' => null,
                    'trashed_at' => null,
                    'purge_at' => null,
                    'created_by_user_id' => $user->id,
                    'updated_by_user_id' => $user->id,
                    'deleted_by_user_id' => null,
                    'restored_by_user_id' => null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                $signedAmount = $type === MovementType::Income ? $amountCents : -$amountCents;
                $entries[] = [
                    'movement_id' => $movementId,
                    'project_id' => $project->id,
                    'financial_account_id' => $checking->id,
                    'signed_amount_cents' => $signedAmount,
                    'occurred_on' => $occurredOn,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
                if ($destinationId !== null) {
                    $entries[] = [
                        'movement_id' => $movementId,
                        'project_id' => $project->id,
                        'financial_account_id' => $destinationId,
                        'signed_amount_cents' => $amountCents,
                        'occurred_on' => $occurredOn,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
                if ($index % 10 === 0) {
                    $movementTags[] = [
                        'movement_id' => $movementId,
                        'tag_id' => $tag->id,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }

            DB::transaction(function () use ($movements, $entries, $movementTags): void {
                DB::table('movements')->insert($movements);
                DB::table('account_entries')->insert($entries);
                if ($movementTags !== []) {
                    DB::table('movement_tag')->insert($movementTags);
                }
            });
            $this->output->progressAdvance($size);
        }
        $this->output->progressFinish();

        return [$project, [$checking->id, $savings->id, $investment->id], $expenseCategories->first()->id, $tag->id];
    }

    /** Un gasto de cada diez se vincula al mismo evento y queda cubierto por una reserva previa. */
    private function prepareBudgetLinks(Project $project, CarbonImmutable $month): array
    {
        $actor = $project->activeMembers()->sole();
        $payments = $project->movements()->where('type', MovementType::Expense)->whereRaw('MOD(id, 10) = 1');
        $amount = (int) (clone $payments)->sum('amount_cents');
        $start = $month->subYears(4)->startOfYear();
        $end = $month->endOfYear();
        $attributes = [
            'color' => '#147d68', 'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
        ];
        $fund = $project->budgetFunds()->create(['name' => 'Viajes', 'icon' => 'wallet'] + $attributes);
        $cycle = $fund->cycles()->create([
            'project_id' => $project->id, 'start_month' => $start, 'due_on' => $end,
            'target_cents' => $amount, 'opening_cents' => $amount,
        ]);
        $tag = $project->tags()->create([
            'name' => 'Vacaciones', 'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
        ]);
        $event = $project->budgetEvents()->create([
            'name' => 'Vacaciones', 'icon' => 'travel', 'tag_id' => $tag->id, 'fund_id' => $fund->id,
            'starts_on' => $month, 'ends_on' => $end, 'limit_cents' => $amount,
        ] + $attributes);
        $fund->forceFill(['first_used_at' => now()])->save();
        $event->forceFill(['first_used_at' => now()])->save();
        DB::table('budget_movement_links')->insertUsing(
            ['project_id', 'movement_id', 'cycle_id', 'event_id', 'covered_cents', 'created_by_user_id', 'created_at', 'updated_at'],
            (clone $payments)->selectRaw('project_id, id, ?, ?, amount_cents, created_by_user_id, created_at, updated_at', [$cycle->id, $event->id])
        );
        DB::table('movement_tag')->insertUsing(
            ['movement_id', 'tag_id', 'created_at', 'updated_at'],
            (clone $payments)->selectRaw('id, ?, created_at, updated_at', [$tag->id])
        );

        return [$event, $cycle, $amount, (int) $payments->where('occurred_on', '>=', $month->startOfYear()->toDateString())->sum('amount_cents')];
    }

    private function measureBudgets(Project $project, CarbonImmutable $month, BuildFinancialReport $reports, array $scenario): bool
    {
        [$event, $cycle, $expected, $thisYear] = $scenario;
        $balances = app(AdvancedBudgetBalances::class);
        $available = $spent = $annual = null;
        $this->measure('Saldo de fondo y evento', 1200, function () use ($balances, $cycle, $event, &$available, &$spent): void {
            $available = $balances->cycle($cycle)['available_cents'];
            $spent = $balances->event($event)['spent_cents'];
        });
        $this->measure('Informe anual por fondo y evento', 2500, function () use ($project, $event, $month, $reports, &$annual): void {
            $annual = $reports->year($project, $month->year, ['fund' => $event->fund_id, 'event' => $event->id]);
        });
        $this->measure('Cierre mensual', 1200, fn () => app(BuildMonthlyClosure::class)->handle($project, $month));

        return $expected > 0 && $available === 0 && $spent === $expected
            && $annual['expense_cents'] === $thisYear && $annual['consumed_cents'] === 0;
    }

    /** Usa el último mes completo para que la muestra no dependa del día de ejecución. */
    private function measureStatistics(Project $project, CarbonImmutable $month): bool
    {
        $viewer = $project->activeMembers()->sole();
        $period = StatisticsMonth::through($month);
        $query = ['mode' => 'average_6', 'month' => $month->format('Y-m'), 'day' => 28];
        $compare = function () use ($project, $viewer, $query): array {
            $plan = app(ComparisonPeriods::class)->resolve($query) + ['actualOnly' => true];

            return $plan + app(BuildPeriodComparison::class)->handle($project, $viewer, $plan, [])
                + ['periodQuery' => $query, 'filters' => []];
        };
        $analysis = $detail = $series = $flow = null;
        $this->measure('Gasto frente a la media de 6 meses', 2500, function () use ($compare, $project, &$analysis): void {
            $data = $compare();
            $names = $project->categories()->whereNotNull('parent_id')->pluck('name', 'id');
            $analysis = app(AnalyzeSpending::class)->handle($data['comparisons'][0], $data['samples'], $names);
        });
        $this->measure('Detalle paginado del gasto', 2500, function () use ($compare, $project, &$detail): void {
            $detail = app(BuildReportDetail::class)->handle($project, $compare(), [
                'source' => 'spending', 'metric' => 'expense_cents', 'item' => 0,
            ]);
        });
        $this->measure('Indicadores de 12 meses', 2500, function () use ($project, $viewer, $month, &$series): void {
            $series = app(BuildIndicatorTimeline::class)->handle($project, $viewer, $month->subMonths(11), $month)['timeline'];
        });
        $this->measure('Saldo, presupuesto y gastos', 1200, function () use ($project, $viewer, $period, &$flow): void {
            $flow = app(BuildMoneyFlow::class)->handle($project, $viewer, $period, ['group' => 'expenses']);
        });

        // En este conjunto solo hay gastos ordinarios, sin devoluciones ni adelantos.
        $expenses = $project->movements()->where('type', MovementType::Expense)
            ->where('occurred_on', '>=', $month->toDateString());
        $cut = (int) (clone $expenses)->where('occurred_on', '<=', $month->day(28)->toDateString())->sum('amount_cents');
        $full = (int) $expenses->where('occurred_on', '<=', $period->end->toDateString())->sum('amount_cents');
        $last = $series->last();

        return $analysis['periods'] === 6 && $analysis['summary']['current']['net_cents'] === $cut
            && $detail['values'][0] === $cut && $detail['entries']->isNotEmpty()
            && $series->count() === 12 && count($last['values']) === 10 && $last['report']['expense_cents'] === $full
            && $flow['balanced'] && $flow['entries']->isNotEmpty() && $flow['report']['expense_cents'] === $full
            && $flow['report']['consumed_cents'] === $last['report']['consumed_cents']
            && $flow['closing'] === $flow['opening'] + $flow['added'] + $flow['change'];
    }

    private function measurePlanning(Project $project, CarbonImmutable $today): bool
    {
        $viewer = $project->activeMembers()->sole();
        $indicators = DashboardLayout::defaults()['indicators'];
        $this->measure('Tarjetas adicionales del resumen', 2500, function () use ($project, $viewer, $today, $indicators, &$cards): void {
            $cards = app(BuildDashboardCards::class)->handle($project, $viewer, $today, array_keys(DashboardLayout::BLOCKS), $indicators);
        });
        if ($cards['indicators']->count() !== count($indicators) || $cards['funds']->isEmpty()) {
            return false;
        }

        $net = app(BuildNetWorth::class)->handle($project, viewer: $viewer)['net_cents'];
        $evolution = app(BuildNetWorthEvolution::class);
        $from = $today->startOfMonth()->subMonths(59);
        $this->measure('Patrimonio de 60 meses', 2500, function () use ($project, $viewer, $evolution, $from, $today, &$history): void {
            $history = $evolution->handle($project, $viewer, $from, $today, 'monthly', false, null);
        });
        if ($history['timeline']->count() !== 60 || $history['detail']['net_cents'] !== $net || $history['timeline']->last()['net_cents'] !== $net) {
            return false;
        }

        // Crear las alternativas fuera del tiempo de consulta y descartarlas antes de medir el CSV y los lotes.
        DB::beginTransaction();
        try {
            $start = $today->startOfMonth()->addMonth();
            $ids = [];
            foreach (['income', 'investment', 'loan'] as $kind) {
                $change = ['kind' => $kind, 'name' => $kind, 'start_on' => $start->toDateString()];
                $change += $kind === 'loan'
                    ? ['amount_cents' => 1200000, 'rate_milli' => 3500, 'term_months' => 60]
                    : ['amount_cents' => 10000, 'direction' => 'increase', 'frequency' => 'monthly'];
                $ids[] = app(PersonalPlanning::class)->saveScenario($project, $viewer, [
                    'name' => $kind, 'start_month' => $start->format('Y-m'), 'duration_months' => 120, 'changes' => [$change],
                ])->id;
            }
            $this->measure('Tres escenarios de 120 meses', 2500, function () use ($project, $viewer, $ids, &$plans): void {
                $plans = app(BuildScenarioProjection::class)->handle($project, $viewer, $ids);
            });
            foreach ($plans as $plan) {
                if (count($plan['months']) !== 120 || array_sum(array_column($plan['years'], 'months')) !== 120
                    || array_sum(array_column(array_column($plan['months'], 'projected'), 'savings_cents')) !== $plan['total']['projected']['savings_cents']) {
                    return false;
                }
            }

            return $plans->keys()->all() === $ids && $plans[$ids[0]]['total']['delta']['savings_cents'] === 1200000
                && $plans[$ids[1]]['total']['delta']['cash_change_cents'] === -1200000
                && $plans[$ids[2]]['loans'][0]['remaining_cents'] === 0;
        } finally {
            DB::rollBack();
        }
    }

    /** Incluye los controles y la escritura reales, tras medir el conjunto de datos original. */
    private function measureBatch(Project $project, int $sourceId, int $targetId): bool
    {
        $size = BulkMovementSelection::PAGE_SIZE;
        $actor = $project->activeMembers()->sole();
        $rows = $project->movements()->ordinaryManual()->where('type', MovementType::Expense)
            ->latest('occurred_on')->latest('id')->limit($size)->get();
        $ids = $rows->modelKeys();
        $page = app(BulkMovementSelection::class)->page($project, $actor, $rows, $ids);
        $input = ['ids' => $ids, 'page_token' => $page['token'], 'changes' => ['financial_account_id' => $targetId]];
        $reviews = app(MovementBatchReview::class);
        $confirm = app(ConfirmMovementBatch::class);
        $token = null;
        $receipt = null;
        $source = $project->financialAccounts()->findOrFail($sourceId);
        $target = $project->financialAccounts()->findOrFail($targetId);
        $amount = $rows->sum('amount_cents');
        $sourceAfter = $source->currentBalanceCents() + $amount;
        $targetAfter = $target->currentBalanceCents() - $amount;

        $this->measure("Revisar $size gastos", 2500, function () use ($reviews, $project, $actor, $input, &$token): void {
            $token = DB::transaction(function () use ($reviews, $project, $actor, $input) {
                $review = $reviews->build($project, $actor, $input);

                return $reviews->seal($project, $actor, $input, $review);
            });
        });

        if (! $token) {
            return false;
        }

        $this->measure("Confirmar $size gastos", 2500, function () use ($confirm, $project, $actor, $token, &$receipt): void {
            $receipt = $confirm->handle($project, $actor, $token, true);
        }, warm: false);

        return $receipt['count'] === $size && ! $receipt['replayed']
            && $confirm->handle($project, $actor, $token, true)['replayed']
            && $source->currentBalanceCents() === $sourceAfter && $target->currentBalanceCents() === $targetAfter
            && $project->movements()->whereKey($ids)->where('financial_account_id', $targetId)->count() === $size
            && $project->auditLogs()->where('action', 'batch_updated')->where('after_values->batch_id', $receipt['batch'])->count() === $size;
    }

    private function measure(string $label, int $budgetMs, callable $operation, bool $warm = true): void
    {
        if ($warm) {
            $operation();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $startedAt = hrtime(true);
        $operation();
        $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        DB::flushQueryLog();

        $this->results[] = [
            'label' => $label,
            'elapsed_ms' => $elapsedMs,
            'database_ms' => (float) collect($queries)->sum('time'),
            'slowest_ms' => (float) collect($queries)->max('time'),
            'queries' => count($queries),
            'budget_ms' => $budgetMs,
            'passed' => $elapsedMs <= $budgetMs,
        ];
    }
}
