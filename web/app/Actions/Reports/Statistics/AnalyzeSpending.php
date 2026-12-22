<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use Illuminate\Support\Collection;

/** Compara los agregados del informe sin leer movimientos individuales ni redondear tickets intermedios. */
final readonly class AnalyzeSpending
{
    public function __construct(private IndicatorCalculator $calculator) {}

    /** @param Collection<int,string> $subcategoryNames */
    public function handle(array $selected, Collection $references, Collection $subcategoryNames): array
    {
        $current = $this->periods(collect([$selected]));
        $baseline = $this->periods($references);
        $categories = $this->groups($current, $baseline, 'category_id')->map(function (array $category) use ($subcategoryNames) {
            $children = $this->groups($category['current'], $category['baseline'], 'subcategory_id');
            $subcategories = $children->contains(fn ($child) => $child['id'] !== null)
                ? $children->map(fn ($child) => [
                    'subcategory_id' => $child['id'],
                    'name' => $child['id'] === null ? 'Sin subcategoría' : $subcategoryNames->get($child['id'], 'Subcategoría archivada'),
                    ...$this->compare($child['current'], $child['baseline']),
                ])->values()
                : collect();

            return [
                'category_id' => $category['id'],
                'name' => $category['name'],
                'color' => $category['color'],
                'subcategories' => $subcategories,
                ...$this->compare($category['current'], $category['baseline']),
            ];
        })->sortByDesc(fn ($row) => abs($row['change']['difference_cents'] ?? $row['current']['net_cents'] ?? $row['baseline']['net_cents'] ?? 0))->values();

        return [
            'summary' => $this->compare($current, $baseline),
            'categories' => $categories,
            'periods' => $baseline['count'],
        ];
    }

    private function periods(Collection $reports): array
    {
        $known = $reports->where('known', true)->where('planned', false);

        return [
            'count' => $known->count(),
            'days' => $known->sum(fn ($item) => (int) $item['start']->diffInDays($item['end']->startOfDay()) + 1),
            'rows' => $known->flatMap(fn ($item) => $item['categories']->flatMap(fn ($row) => $row['parts'])),
        ];
    }

    /** Los meses conocidos sin pagos siguen en el divisor al abrir una categoría. */
    public function scopeTotals(Collection $reports, ?int $group, ?int $child): array
    {
        $periods = $this->scope($reports, $group, $child);

        return $this->totals($periods) + ['days' => $periods['days']];
    }

    public function scopeChange(array $selected, Collection $references, ?int $group, ?int $child): array
    {
        return $this->compare(
            $this->scope(collect([$selected]), $group, $child),
            $this->scope($references, $group, $child),
        );
    }

    private function scope(Collection $reports, ?int $group, ?int $child): array
    {
        $periods = $this->periods($reports);
        $periods['rows'] = $periods['rows']->filter(fn ($row) => ($group === null || (int) $row['category_id'] === $group)
            && ($child === null || (int) $row['subcategory_id'] === $child));

        return $periods;
    }

    /** Cada lado conserva el mismo divisor, también si no hubo compras de esta categoría. */
    private function groups(array $current, array $baseline, string $key): Collection
    {
        $left = $current['rows']->groupBy($key);
        $right = $baseline['rows']->groupBy($key);

        return $left->union($right)->map(function (Collection $rows, $id) use ($key, $left, $right, $current, $baseline) {
            $first = $rows->first();

            return [
                'id' => $first[$key], 'name' => $first['name'], 'color' => $first['color'],
                'current' => ['rows' => $left->get($id, collect())] + $current,
                'baseline' => ['rows' => $right->get($id, collect())] + $baseline,
            ];
        });
    }

    private function totals(array $periods): array
    {
        $rows = $periods['rows'];
        $count = $periods['count'];
        $purchases = $rows->sum('purchases');
        $amount = $rows->sum('purchase_cents');
        $refunds = $rows->sum('refund_cents');
        $gross = $rows->sum('gross_cents');

        return [
            'net_cents' => $this->calculator->mean($gross - $refunds, $count),
            'purchase_cents' => $this->calculator->mean($amount, $count),
            'refund_cents' => $this->calculator->mean($refunds, $count),
            'other_cents' => $this->calculator->mean($gross - $amount, $count),
            'count_hundredths' => $this->calculator->mean($purchases, $count, 100),
            'weekly_hundredths' => $this->calculator->mean($purchases, $periods['days'], 700),
            'ticket_cents' => $this->calculator->mean($amount, $purchases),
            'total_purchases' => $purchases,
            'total_purchase_cents' => $amount,
            'total_net_cents' => $gross - $refunds,
        ];
    }

    private function compare(array $current, array $baseline): array
    {
        $a = $this->totals($current);
        $b = $this->totals($baseline);
        $known = $current['count'] && $baseline['count'];
        $change = $this->calculator->change($a['net_cents'] ?? 0, $known ? $b['total_net_cents'] : null, $baseline['count']);
        $effects = [];
        if ($known) {
            if ($a['total_purchases'] && $b['total_purchases']) {
                // Coste de las compras actuales si cada una hubiera costado la media de referencia.
                $expected = $this->calculator->mean($b['total_purchase_cents'], $b['total_purchases'], $a['total_purchases']);
                $effects['frequency'] = $expected - $b['purchase_cents'];
                $effects['ticket'] = $a['purchase_cents'] - $expected;
            } elseif ($a['total_purchases'] || $b['total_purchases']) {
                $effects['unpaired'] = $a['purchase_cents'] - $b['purchase_cents'];
            }
            $effects['refunds'] = $b['refund_cents'] - $a['refund_cents'];
            $effects['other'] = $a['other_cents'] - $b['other_cents'];
            $rounding = $change['difference_cents'] - array_sum($effects);
            if ($rounding !== 0) {
                $effects['rounding'] = $rounding;
            }
        }

        return ['current' => $a, 'baseline' => $b, 'change' => $change, 'effects' => $effects];
    }
}
