<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Actions\Advances\AdvanceMovementFilters;
use App\Actions\CustomFields\ApplyCustomFieldFilters;
use App\Enums\MovementType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class MovementFilters
{
    public const PERIODS = [
        'this_month' => 'Este mes',
        'last_month' => 'Mes anterior',
        'last_30_days' => 'Últimos 30 días',
        'this_year' => 'Año actual',
        'fixed_month' => 'Mes fijo',
        'range' => 'Intervalo fijo',
    ];

    public function __construct(private ApplyCustomFieldFilters $customFields) {}

    /** El formulario también puede enviar controles, fechas inactivas o campos vacíos. */
    public function criteria(Project $project, array $input): array
    {
        return Arr::only($input, $this->keys($this->rules($project, $input['period'] ?? null)));
    }

    private function keys(array $rules): array
    {
        return array_filter(array_keys($rules), fn ($key) => ! str_contains($key, '.'));
    }

    /** Las referencias se comprueban tanto al guardar como al volver a abrir. */
    public function validate(Project $project, array $payload, ?Builder $query = null): array
    {
        $rules = $this->rules($project, $payload['period'] ?? null);
        if (array_diff(array_keys($payload), $this->keys($rules))) {
            throw ValidationException::withMessages(['payload' => 'Hay campos que no se pueden guardar.']);
        }
        $data = Validator::make($payload, $rules, [
            'period.*' => 'Selecciona un periodo válido.',
            'month.*' => 'Selecciona un mes válido.',
            'from.*' => 'Introduce una fecha de inicio válida.',
            'to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'to.*' => 'Introduce una fecha de fin válida.',
            'exists' => 'Revisa los criterios. Alguno ya no está disponible en este proyecto.',
        ])->validate();
        foreach ($data['custom_filters'] ?? [] as $id => $filter) {
            $data['custom_filters'][$id] = array_filter($filter, filled(...));
        }
        $data['custom_filters'] = array_filter($data['custom_filters'] ?? [], filled(...));
        $this->customFields->handle($data['custom_filters'], $project, $query);

        return array_filter($data, filled(...));
    }

    /** Solo al abrir se traducen los periodos relativos a parámetros de consulta concretos. */
    public function resolve(array $criteria): array
    {
        $period = Arr::pull($criteria, 'period');
        $today = CarbonImmutable::today('Europe/Madrid');

        return $criteria + match ($period) {
            'this_month' => ['month' => $today->format('Y-m')],
            'last_month' => ['month' => $today->subMonthNoOverflow()->format('Y-m')],
            'last_30_days' => ['from' => $today->subDays(29)->toDateString(), 'to' => $today->toDateString()],
            'this_year' => ['from' => $today->startOfYear()->toDateString(), 'to' => $today->endOfYear()->toDateString()],
            'fixed_month', 'range' => [],
        };
    }

    public function fromQuery(Project $project, array $input, ?Builder $query = null): array
    {
        $input['period'] = filled($input['from'] ?? null) || filled($input['to'] ?? null) ? 'range' : 'fixed_month';
        $input['month'] ??= CarbonImmutable::today('Europe/Madrid')->format('Y-m');

        return $this->validate($project, $this->criteria($project, $input), $query);
    }

    /** @return array{array, CarbonImmutable, CarbonImmutable} */
    public function apply(Project $project, array $input, Builder $query): array
    {
        $filters = $this->resolve($this->fromQuery($project, $input, $query));
        if (filled($input['movement'] ?? null)) {
            $filters += Validator::make($input, ['movement' => ['integer', 'min:1']])->validate();
            $query->whereKey($filters['movement']);
        }
        [$start, $end] = $this->bounds($filters);

        $query->forBudgetLinks($filters)->whereBetween('occurred_on', [$start->toDateString(), $end->toDateString()])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['account'] ?? null, fn ($q, $id) => $q->where(fn ($accounts) => $accounts
                ->where('financial_account_id', $id)->orWhere('destination_account_id', $id)))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['member'] ?? null, fn ($q, $id) => $q->where('paid_by_user_id', $id))
            ->when($filters['tag'] ?? null, fn ($q, $id) => $q->whereHas('tags', fn ($tags) => $tags->whereKey($id)))
            ->when(isset($filters['search']), fn ($q) => $q->where('concept', 'like', '%'.addcslashes($filters['search'], '\\%_').'%'));
        AdvanceMovementFilters::apply($query, $filters);

        return [$filters, $start, $end];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function bounds(array $filters): array
    {
        if (isset($filters['month'])) {
            $start = CarbonImmutable::parse($filters['month'].'-01', 'Europe/Madrid');

            return [$start, $start->endOfMonth()];
        }

        return [
            CarbonImmutable::parse($filters['from'], 'Europe/Madrid'),
            CarbonImmutable::parse($filters['to'], 'Europe/Madrid'),
        ];
    }

    public function previews(): array
    {
        $ranges = [];
        foreach (['this_month', 'last_month', 'last_30_days', 'this_year'] as $period) {
            [$start, $end] = $this->bounds($this->resolve(['period' => $period]));
            $ranges[$period] = $start->format('d/m/Y').' — '.$end->format('d/m/Y');
        }

        return $ranges;
    }

    public function options(Project $project): array
    {
        return [
            'advanceParties' => $project->advanceParties()->orderBy('name')->get(),
            'advanceStates' => AdvanceMovementFilters::STATES,
            'categories' => $project->categories()->whereNull('parent_id')->orderByRaw('archived_at is not null')->orderBy('position')->get(),
            'accounts' => $project->financialAccounts()->orderByRaw('archived_at is not null')->orderBy('position')->get(),
            'members' => $project->activeMembers()->orderBy('name')->get(),
            'budgetFunds' => $project->budgetFunds()->orderByRaw('archived_at is not null')->orderBy('name')->get(),
            'budgetEvents' => $project->budgetEvents()->orderByRaw('archived_at is not null')->latest('starts_on')->get(),
            'tags' => $project->tags()->orderByRaw('archived_at is not null')->orderBy('name')->get(),
            'customFieldDefinitions' => $project->customFieldDefinitions()->orderByRaw('archived_at is not null')->orderBy('position')->get(),
        ];
    }

    private function rules(Project $project, mixed $period): array
    {
        $historical = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $project->id);
        $rules = [
            'period' => ['required', Rule::in(array_keys(self::PERIODS))],
            'type' => ['nullable', Rule::enum(MovementType::class)],
            'account' => ['bail', 'nullable', 'integer', $historical('financial_accounts')],
            'category' => ['bail', 'nullable', 'integer', $historical('categories')->whereNull('parent_id')],
            'member' => ['bail', 'nullable', 'integer', Rule::exists('project_members', 'user_id')
                ->where('project_id', $project->id)->whereNull('removed_at')],
            'tag' => ['bail', 'nullable', 'integer', $historical('tags')],
            'fund' => ['bail', 'nullable', 'integer', $historical('budget_funds')],
            'event' => ['bail', 'nullable', 'integer', $historical('budget_events')],
            'search' => ['nullable', 'string', 'max:180'],
            ...AdvanceMovementFilters::rules($project),
            'custom_filters' => ['nullable', 'array'],
            'custom_filters.*' => ['array:value,min,max,from,to'],
            'custom_filters.*.*' => ['nullable', 'string', 'max:255'],
        ];
        if ($period === 'fixed_month') {
            $rules['month'] = ['required', 'date_format:Y-m'];
        } elseif ($period === 'range') {
            $rules['from'] = ['required', 'date_format:Y-m-d'];
            $rules['to'] = ['required', 'date_format:Y-m-d', 'after_or_equal:from'];
        }

        return $rules;
    }
}
