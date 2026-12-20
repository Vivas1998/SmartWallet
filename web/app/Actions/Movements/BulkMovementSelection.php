<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use App\Enums\FinancialAccountType;
use App\Enums\MovementType;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class BulkMovementSelection
{
    public const PAGE_SIZE = 30;

    public function __construct(private MovementFormOptions $forms, private BatchBudgetLinks $budgets) {}

    /** Se firma la página servida, sin conservar selecciones en la sesión ni en los enlaces. */
    public function page(Project $project, User $actor, Collection $rows, array $ordinary): array
    {
        $blocked = [];
        foreach ($rows as $row) {
            if (in_array($row->id, $ordinary, true) && ! $row->goal_allocation_exists && ! $row->refunds_exists
                && $row->category_id && $row->financial_account_id) {
                continue;
            }

            $blocked[$row->id] = match (true) {
                (bool) $row->loan_id => 'Crédito',
                $row->leftover_allocation_exists => 'Cierre mensual',
                $row->type === MovementType::InvestmentContribution => 'Inversión',
                $row->type === MovementType::Transfer, (bool) $row->transfer_pair => 'Transferencia',
                $row->type === MovementType::Refund => 'Devolución',
                $row->refunded_cents > 0 => 'Gasto con devolución',
                $row->refunds_exists => 'Devolución en la papelera',
                $row->budgetLink?->cycle_id => 'Fondo',
                (bool) $row->advance => 'Adelanto',
                $row->advanceOperations->isNotEmpty() => 'Compensación de adelanto',
                (bool) $row->plannedMovement => 'Planificación',
                $row->recurrence_template_id || $row->recurrence_occurrence_id || $row->generated_automatically_at => 'Recurrencia',
                $row->goal_allocation_exists => 'Objetivo de ahorro',
                ! $row->category_id || ! $row->financial_account_id => 'Revisar cuenta o categoría',
                default => 'Operación vinculada',
            };
        }
        $eligible = array_values(array_diff($rows->pluck('id')->all(), array_keys($blocked)));

        return [
            'blocked' => $blocked,
            'count' => count($eligible),
            'token' => Crypt::encryptString(json_encode([$project->id, $actor->id, $eligible], JSON_THROW_ON_ERROR)),
        ];
    }

    /** @return Collection<int, Movement> */
    public function rows(Project $project, User $actor, array $input): Collection
    {
        $data = Validator::make($input, [
            'page_token' => ['required', 'string', 'max:4096'],
            'ids' => ['bail', 'required', 'array', 'list', 'min:1', 'max:'.self::PAGE_SIZE],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'ids.required' => 'Selecciona al menos un movimiento.',
            'ids.max' => 'Solo puedes seleccionar 30 movimientos de la página actual.',
            'ids.*.distinct' => 'Hay movimientos repetidos en la selección.',
        ])->validate();

        $ids = array_map('intval', $data['ids']);
        try {
            $page = json_decode(Crypt::decryptString($data['page_token']), true);
        } catch (DecryptException) {
            $page = null;
        }
        if (! is_array($page) || ($page[0] ?? null) !== $project->id || ($page[1] ?? null) !== $actor->id
            || ! is_array($page[2] ?? null) || array_diff($ids, $page[2])) {
            throw ValidationException::withMessages(['ids' => 'Selecciona solo filas compatibles de esta página. Recarga el listado si ha cambiado.']);
        }

        // Una devolución en la papelera aún puede restaurarse con su clasificación original.
        $rows = $project->movements()->whereKey($ids)->ordinaryManual(true)
            ->whereNotNull('category_id')->whereNotNull('financial_account_id')
            ->whereDoesntHave('goalAllocation')->whereDoesntHave('refunds')
            ->with([
                'category', 'subcategory', 'paidBy', 'tags', 'customFieldValues.definition',
                'budgetLink.event.tag', 'budgetLink.cycle.fund',
                // La revisión también comprueba el saldo de origen cuando solo se reclasifica.
                'account' => fn ($account) => $account->withSum('entries as entries_total', 'signed_amount_cents'),
            ])
            ->latest('occurred_on')->latest('id')->get();
        if ($rows->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'Algún movimiento ya no se puede editar en lote. Actualiza el listado y vuelve a seleccionar.']);
        }

        return $rows;
    }

    public function options(Project $project, Collection $rows): array
    {
        $form = $this->forms->handle($project);
        $types = $rows->pluck('type')->uniqueStrict();
        $firstDate = $rows->min('occurred_on')->toDateString();
        $categories = $form['categories']->filter(fn ($category) => $types->count() === 1
            && $category->type->value === $types->first()->value);
        $assigned = $rows->flatMap(fn ($row) => $row->tags->modelKeys())->unique();

        return [
            ...$this->budgets->options($project, $rows),
            'mixed' => $types->count() > 1,
            'categories' => $categories,
            'currentCategories' => $rows->pluck('category_id')->unique()->values(),
            'accounts' => $form['accounts']->filter(fn ($account) => $account->initial_balance_date->toDateString() <= $firstDate
                && $types->every(fn ($type) => in_array($account->type, FinancialAccountType::forManualMovement($type), true))),
            'members' => $form['members'],
            'tags' => $form['tags'],
            'assignedTags' => $assigned,
            'fields' => $form['customFieldDefinitions']->filter(fn ($field) => $types->every(fn ($type) => $field->appliesTo($type))),
        ];
    }
}
