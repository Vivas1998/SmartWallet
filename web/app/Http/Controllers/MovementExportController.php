<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\MovementFilters;
use App\Models\Movement;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MovementExportController extends Controller
{
    public function export(Request $request, Project $project, MovementFilters $filtering): StreamedResponse
    {
        $this->authorize('viewPrivateDetails', $project);
        $validated = $request->validate([
            'scope' => ['required', Rule::in(['filtered', 'all'])],
        ]);

        $query = $this->baseQuery($project)->whereNull('trashed_at');
        $suffix = 'completo';
        if ($validated['scope'] === 'filtered') {
            [$filters, $from, $to] = $filtering->apply($project, $request->query(), $query);
            $suffix = isset($filters['from']) ? $from->toDateString().'-'.$to->toDateString().'-filtrado' : $filters['month'].'-filtrado';
        }

        return $this->download($query, $project, $suffix, false);
    }

    public function trash(Project $project): StreamedResponse
    {
        $this->authorize('exportTrash', $project);

        return $this->download(
            $this->baseQuery($project)->whereNotNull('trashed_at'),
            $project,
            'papelera',
            true,
        );
    }

    private function baseQuery(Project $project): Builder
    {
        return Movement::query()->where('project_id', $project->id)->withBudgetDetails()->with([
            'account', 'destinationAccount', 'paidBy', 'category', 'subcategory', 'tags', 'customFieldValues.definition',
        ]);
    }

    private function download(Builder $query, Project $project, string $suffix, bool $trash): StreamedResponse
    {
        $filename = 'smartwallet-'.Str::slug($project->name).'-movimientos-'.$suffix.'.csv';
        $customFieldDefinitions = $project->customFieldDefinitions()->orderBy('position')->orderBy('name')->get();

        return response()->streamDownload(function () use ($query, $project, $trash, $customFieldDefinitions): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            $headers = ['Proyecto', 'Tipo', 'Cuenta de origen', 'Cuenta de destino', 'Pagado o recibido por', 'Concepto', 'Importe', 'Fecha', 'Categoría', 'Subcategoría', 'Etiquetas', 'Notas'];
            foreach ($customFieldDefinitions as $definition) {
                $headers[] = 'Campo: '.$definition->name;
            }
            array_push($headers, 'Capital devuelto', 'Intereses', 'Comisiones', 'Impacto presupuestario del crédito');
            array_push($headers, 'Evento o viaje', 'Fondo', 'Vencimiento del ciclo', 'Cubierto por el fondo', 'Devuelto al fondo', 'Consumo mensual', 'Presupuesto recuperado');
            if ($trash) {
                array_push($headers, 'Estado', 'Eliminación definitiva');
            }
            $this->putRow($output, $headers);

            $query->orderBy('id')->chunkById(500, function ($movements) use ($output, $project, $trash, $customFieldDefinitions): void {
                foreach ($movements as $movement) {
                    $customValues = $movement->customFieldValues->keyBy('custom_field_definition_id');
                    $row = [
                        $project->name,
                        $movement->typeLabel(),
                        $movement->account?->name ?? '',
                        $movement->destinationAccount?->name ?? '',
                        $movement->paidBy?->name ?? '',
                        $movement->concept,
                        number_format($movement->amount_cents / 100, 2, ',', ''),
                        $movement->occurred_on->format('d/m/Y'),
                        $movement->category?->name ?? '',
                        $movement->subcategory?->name ?? '',
                        $movement->tags->sortBy('name')->pluck('name')->implode(', '),
                        $movement->notes ?? '',
                    ];
                    foreach ($customFieldDefinitions as $definition) {
                        $row[] = $customValues->get($definition->id)?->displayValue() ?? '';
                    }
                    foreach (['principal_cents', 'interest_cents', 'fee_cents', 'budget_amount_cents'] as $field) {
                        $row[] = ! $movement->loan_id || $movement->$field === null ? '' : number_format($movement->$field / 100, 2, ',', '');
                    }
                    $details = $movement->budgetDetails();
                    $money = fn (?int $cents) => $cents === null ? '' : number_format($cents / 100, 2, ',', '');
                    array_push($row, $details['event'] ?? '', $details['fund'] ?? '', $details['cycle'] ?? '',
                        $money($details['fund'] ? $details['covered'] : null),
                        $money($details['fund'] && ! $trash ? $details['returned'] : null),
                        $money($details['impact'] >= 0 ? $details['impact'] : null),
                        $money($details['impact'] < 0 ? -$details['impact'] : null));
                    if ($trash) {
                        array_push($row, 'Papelera', $movement->purge_at?->timezone('Europe/Madrid')->format('d/m/Y H:i') ?? '');
                    }
                    $this->putRow($output, $row);
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param resource $output @param list<string> $row */
    private function putRow($output, array $row): void
    {
        fputcsv($output, array_map([$this, 'safeCell'], $row), ';', '"', '', "\r\n");
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[\p{Z}\p{C}]*[=+\-@＝＋－＠\t\r\n]/u', $value) === 1 ? "'".$value : $value;
    }
}
