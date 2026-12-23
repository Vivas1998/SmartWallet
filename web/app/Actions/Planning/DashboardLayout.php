<?php

declare(strict_types=1);

namespace App\Actions\Planning;

use App\Enums\FinancialIndicator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DashboardLayout
{
    // Los avisos operativos y la cabecera se renderizan fuera de esta lista.
    public const BLOCKS = [
        'month' => 'Resumen mensual',
        'net_worth' => 'Patrimonio',
        'accounts' => 'Cuentas',
        'movements' => 'Últimos movimientos',
        'budget' => 'Presupuesto',
        'upcoming' => 'Próximos pagos',
        'categories' => 'Categorías',
        'indicators' => 'Indicadores',
        'loans' => 'Créditos',
        'savings' => 'Ahorro',
        'advances' => 'Adelantos',
        'funds' => 'Fondos',
    ];

    private const DEFAULT_VISIBLE = ['month', 'net_worth', 'accounts', 'movements'];

    public static function revision(array $layout): string
    {
        return hash('sha256', json_encode($layout, JSON_THROW_ON_ERROR));
    }

    /** Un solo envío contiene todos los bloques, incluidos los ocultos. */
    public static function fromForm(array $input): array
    {
        $count = count(self::BLOCKS);
        Validator::make(['panel' => $input], [
            'panel' => 'required|array:blocks,revision,reset,indicators',
            'panel.revision' => 'required|string|size:64',
            'panel.reset' => 'sometimes|in:1',
            'panel.blocks' => ['required', 'array:'.implode(',', array_keys(self::BLOCKS)), 'size:'.$count],
            'panel.blocks.*' => 'required|array:position,width,visible',
            'panel.blocks.*.position' => 'exclude_if:panel.reset,1|required|integer|distinct|between:1,'.$count,
            'panel.blocks.*.width' => 'required|string|in:full,half',
            'panel.blocks.*.visible' => 'required|boolean',
            'panel.indicators' => 'sometimes|array|list|max:'.count(FinancialIndicator::cases()),
        ], [
            'panel.blocks.*.position.distinct' => 'Elige una posición distinta para cada bloque.',
        ])->validate();

        if (isset($input['reset'])) {
            return self::defaults();
        }

        $ordered = [];
        foreach ($input['blocks'] as $key => $block) {
            $ordered[(int) $block['position']] = [
                'key' => $key, 'width' => $block['width'], 'visible' => (bool) $block['visible'],
            ];
        }
        ksort($ordered);

        return ['blocks' => array_values($ordered), 'indicators' => $input['indicators'] ?? []];
    }

    public static function defaults(): array
    {
        return [
            'blocks' => array_map(fn ($key) => [
                'key' => $key, 'width' => 'full', 'visible' => in_array($key, self::DEFAULT_VISIBLE, true),
            ], array_keys(self::BLOCKS)),
            'indicators' => [FinancialIndicator::MonthlySavings->value, FinancialIndicator::SavingsRate->value],
        ];
    }

    /** Cada bloque figura una vez, incluso si está oculto. La posición es el orden de la lista. */
    public static function validate(array $layout): void
    {
        Validator::make(['layout' => $layout], [
            'layout' => 'array:blocks,indicators',
            'layout.blocks' => 'required|array|list|size:'.count(self::BLOCKS),
            'layout.blocks.*' => 'required|array:key,width,visible',
            'layout.blocks.*.key' => ['required', 'string', 'distinct:strict', Rule::in(array_keys(self::BLOCKS))],
            'layout.blocks.*.width' => 'required|string|in:full,half',
            'layout.blocks.*.visible' => 'required|boolean:strict',
            'layout.indicators' => 'present|array|list',
            'layout.indicators.*' => ['required', 'string', 'distinct:strict', Rule::enum(FinancialIndicator::class)],
        ])->validate();

        foreach ($layout['blocks'] as $block) {
            if ($block['key'] === 'month' && $block['width'] !== 'full') {
                throw ValidationException::withMessages(['blocks' => 'El resumen de tres círculos requiere el ancho completo.']);
            }
            if ($block['key'] === 'indicators' && $block['visible'] && ! $layout['indicators']) {
                throw ValidationException::withMessages(['indicators' => 'Elige al menos un indicador para mostrar este bloque.']);
            }
        }
    }
}
