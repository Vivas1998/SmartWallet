<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Movements\ProjectTransfers;
use App\Enums\AdvanceOperationKind as Kind;
use App\Enums\CategoryType;
use App\Models\AdvanceOperation;
use App\Models\AdvanceParty;
use App\Models\Category;
use App\Models\Movement;
use App\Models\Project;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class TransferReimbursements
{
    public function __construct(
        private ProjectTransfers $transfers,
        private AdvanceBalances $balances,
        private AdvanceAccounting $accounting,
        private RecordProjectAudit $audit,
    ) {}

    /** El apunte local fija la pareja. Nunca se acepta un segundo identificador del navegador. */
    private function context(Project $project, User $actor, array $seed): array
    {
        $sent = $received = $charge = $receipt = null;
        if (isset($seed['movement_id'])) {
            $local = $project->movements()->whereNotNull('transfer_pair')->whereNull('trashed_at')
                ->lockForUpdate()->findOrFail($seed['movement_id']);
            $pair = Movement::where('transfer_pair', $local->transfer_pair)->whereNull('trashed_at')
                ->orderBy('id')->lockForUpdate()->get()->keyBy('transfer_side');
            $sent = $pair->get('sent');
            $received = $pair->get('received');
            abort_unless($sent && $received && $sent->amount_cents === $received->amount_cents
                && $sent->occurred_on->equalTo($received->occurred_on), 409);
            $seed = [
                'source_id' => $sent->financial_account_id, 'target_id' => $received->financial_account_id,
                'concept' => $sent->concept, 'amount_cents' => $sent->amount_cents,
                'start_on' => $sent->occurred_on->toDateString(),
            ];
        }
        [$from, $to] = $this->transfers->accounts((int) $seed['source_id'], (int) $seed['target_id']);
        abort_unless($this->transfers->allowed($actor, $from, $to, false)
            && ($sent ? ($sent->project_id === $from->project_id && $received->project_id === $to->project_id)
                : $from->project_id === $project->id), 403);

        if ($sent) {
            $charge = $sent->advanceOperations()->whereNull('voided_at')->lockForUpdate()->first();
            $receipt = $received->advanceOperations()->whereNull('voided_at')->lockForUpdate()->first();
            abort_unless((! $charge && ! $receipt) || ($charge?->kind === Kind::TransferSent
                && $receipt?->kind === Kind::TransferReceived && $charge->request_id === $receipt->request_id
                && $charge->project_id === $from->project_id && $receipt->project_id === $to->project_id), 409);
        }
        $date = CarbonImmutable::parse($seed['start_on'], $to->project->timezone);
        if (! $charge && (! $this->transfers->usable($from, $to, $seed['start_on']) || $date->isFuture())) {
            throw ValidationException::withMessages(['start_on' => 'Revisa la fecha, el estado y la moneda de las dos cuentas.']);
        }

        return compact('from', 'to', 'sent', 'received', 'charge', 'receipt', 'date') + ['transfer' => $seed];
    }

    /** El listado privado se consulta después de autorizar ambos proyectos. */
    public function prepare(Project $project, User $actor, array $seed): array
    {
        return DB::transaction(function () use ($project, $actor, $seed) {
            $context = $this->context($project, $actor, $seed);
            if ($context['charge']) {
                return $this->unlinkPreview($context);
            }

            $source = $context['from']->project;
            $items = $this->balances->transferItems($context['to']->project, $context['date']);
            $categories = $source->categories()->whereNull('parent_id')->whereNull('archived_at')
                ->where('type', CategoryType::Expense)->with(['children' => fn ($q) => $q
                ->where('project_id', $source->id)->whereNull('archived_at')->where('type', CategoryType::Expense)])
                ->orderBy('position')->orderBy('name')->get();

            return $context + compact('items', 'categories');
        }, 3);
    }

    public function review(Project $project, User $actor, array $seed, array $data): array
    {
        return DB::transaction(fn () => $this->allocationPreview($this->context($project, $actor, $seed), $data), 3);
    }

    private function allocationPreview(array $context, array $data): array
    {
        if ($context['charge']) {
            $this->changed();
        }
        $source = $context['from']->project;
        $destination = $context['to']->project;
        $party = $destination->advanceParties()->whereNull('archived_at')->lockForUpdate()->find($data['party_id']);
        if (! $party) {
            throw ValidationException::withMessages(['party_id' => 'Elige una ficha activa del destino.']);
        }
        $items = $this->balances->pendingItems($party, $context['date'])->keyBy('id');
        $manual = null;
        if ($data['distribution'] === 'manual') {
            $manual = [];
            foreach ($data['parts'] as $id => $text) {
                if ($text === null) {
                    continue;
                }
                if (! is_int($id) || ! isset($items[$id])) {
                    throw ValidationException::withMessages(['parts' => 'Revisa los adelantos de la ficha seleccionada.']);
                }
                $manual[$id] = Money::toCents($text);
            }
        }
        $split = $this->accounting->distribute($context['transfer']['amount_cents'], $items->pluck('remaining', 'id')->all(), $manual);
        if ($split['difference']) {
            throw ValidationException::withMessages(['parts' => 'Reparte el importe completo de la transferencia sin superar los pendientes.']);
        }
        $rows = [];
        foreach ($split['allocations'] as $id => $amount) {
            $item = $items[$id];
            $rows[$id] = ['concept' => $item->concept, 'date' => $item->occurred_on,
                'amount' => $amount, 'pending' => $item->remaining - $amount];
        }

        $month = $category = $subcategory = null;
        if (! empty($data['consume_budget'])) {
            $month = $data['budget_month'].'-01';
            $categories = $source->categories()->whereNull('archived_at')->where('type', CategoryType::Expense);
            $category = (clone $categories)->whereNull('parent_id')->lockForUpdate()->find($data['category_id']);
            $sub = $data['subcategory_id'] ?? null;
            $subcategory = $sub && $category ? $categories->where('parent_id', $category->id)->lockForUpdate()->find($sub) : null;
            if (! $category || ($sub && ! $subcategory) || $month > CarbonImmutable::today($source->timezone)->toDateString()) {
                throw ValidationException::withMessages(['category_id' => 'Selecciona un mes válido y una categoría y subcategoría activas del origen.']);
            }
        }

        return $this->preview($context, $rows, $party, $month, $category, $subcategory);
    }

    private function unlinkPreview(array $context): array
    {
        $charge = $context['charge'];
        $receipt = $context['receipt'];
        if (! $charge || $receipt->party->archived_at) {
            throw ValidationException::withMessages(['movement' => 'Revisa el vínculo y reactiva la ficha de destino si está archivada.']);
        }
        $rows = [];
        foreach ($receipt->allocations()->orderBy('id')->with(['advance' => fn ($q) => $q->with('movement')
            ->withSum('activeAllocations as applied_cents', 'amount_cents')])->get() as $part) {
            $advance = $part->advance;
            $rows[$advance->id] = ['concept' => $advance->movement->concept, 'date' => $advance->movement->occurred_on->toDateString(),
                'amount' => $part->amount_cents, 'pending' => $advance->amount_cents - $advance->applied_cents + $part->amount_cents];
        }

        return $this->preview($context, $rows, $receipt->party, $charge->budget_month?->toDateString(), $charge->category, $charge->subcategory);
    }

    private function preview(array $context, array $rows, AdvanceParty $party, ?string $month, ?Category $category, ?Category $subcategory): array
    {
        $from = $context['from'];
        $to = $context['to'];
        $snapshot = hash('sha256', json_encode([
            $context['transfer'], $context['sent']?->id, $context['charge']?->id, $context['receipt']?->id,
            $from->project->name, $from->name, $to->project->name, $to->name, $party->id, $party->name,
            $month, $category?->id, $category?->name, $subcategory?->id, $subcategory?->name, $rows,
        ], JSON_THROW_ON_ERROR));

        return $context + compact('rows', 'party', 'month', 'category', 'subcategory', 'snapshot');
    }

    public function confirm(Project $project, User $actor, array $review): string
    {
        return DB::transaction(function () use ($project, $actor, $review) {
            $context = $this->context($project, $actor, $review['seed']);
            $preview = $review['unlink'] ? $this->unlinkPreview($context) : $this->allocationPreview($context, $review['data']);
            if (! hash_equals($preview['snapshot'], $review['snapshot'])) {
                $this->changed();
            }
            if ($review['unlink']) {
                foreach ([$context['charge'], $context['receipt']] as $operation) {
                    $this->log($operation, $actor, true);
                    $operation->update(['voided_at' => now(), 'voided_by_user_id' => $actor->id]);
                }
            } else {
                $this->record($preview, $actor, $review['seed']['request_id']);
            }

            return $context['transfer']['start_on'];
        }, 3);
    }

    private function record(array $preview, User $actor, string $requestId): void
    {
        $from = $preview['from'];
        $to = $preview['to'];
        if (AdvanceOperation::whereIn('project_id', [$from->project_id, $to->project_id])
            ->where('request_id', $requestId)->exists()) {
            $this->changed();
        }
        $transfer = $preview['transfer'];
        $pair = $preview['sent'] ? $preview : $this->transfers->post($from, $to, $actor, $transfer['start_on'], $transfer);
        $common = [
            'amount_cents' => $transfer['amount_cents'], 'occurred_on' => $transfer['start_on'],
            'concept' => $transfer['concept'], 'created_by_user_id' => $actor->id, 'request_id' => $requestId,
        ];
        // Dos operaciones locales con la misma referencia. Solo destino guarda la ficha y los repartos.
        $charge = $from->project->advanceOperations()->create($common + [
            'kind' => Kind::TransferSent, 'movement_id' => $pair['sent']->id,
            'budget_month' => $preview['month'], 'category_id' => $preview['category']?->id,
            'subcategory_id' => $preview['subcategory']?->id,
        ]);
        $receipt = $to->project->advanceOperations()->create($common + [
            'kind' => Kind::TransferReceived, 'movement_id' => $pair['received']->id, 'party_id' => $preview['party']->id,
        ]);
        foreach ($preview['rows'] as $id => $row) {
            $receipt->allocations()->create(['party_id' => $receipt->party_id, 'advance_id' => $id, 'amount_cents' => $row['amount']]);
        }
        $this->log($charge, $actor, false);
        $this->log($receipt, $actor, false);
    }

    private function log(AdvanceOperation $operation, User $actor, bool $cancel): void
    {
        $values = [
            ...$operation->only('party_id', 'movement_id', 'amount_cents', 'category_id', 'subcategory_id'),
            'kind' => $operation->kind->value, 'occurred_on' => $operation->occurred_on->toDateString(),
            'budget_month' => $operation->budget_month?->toDateString(),
            'allocations' => $operation->allocations()->pluck('amount_cents', 'advance_id')->all(),
        ];
        $this->audit->handle($operation->project, $actor, 'advance_operation', $operation->id,
            $cancel ? 'cancelled' : 'created', $cancel ? $values : null, $cancel ? null : $values);
    }

    private function changed(): never
    {
        throw ValidationException::withMessages(['movement' => 'El reparto o la transferencia han cambiado. Revisa de nuevo los dos proyectos.']);
    }
}
