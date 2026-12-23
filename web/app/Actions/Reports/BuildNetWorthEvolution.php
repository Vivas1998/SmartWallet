<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final readonly class BuildNetWorthEvolution
{
    public const FREQUENCIES = [
        'auto' => 'Automática',
        'daily' => 'Diaria',
        'monthly' => 'Mensual',
        'yearly' => 'Anual',
    ];

    public function __construct(private BuildNetWorthHistory $history) {}

    public function handle(
        Project $project,
        User $viewer,
        CarbonImmutable $from,
        CarbonImmutable $through,
        string $frequency,
        bool $archived,
        ?string $selected,
    ): array {
        $days = (int) $from->diffInDays($through) + 1;
        $months = ($through->year - $from->year) * 12 + $through->month - $from->month + 1;
        if ($frequency === 'auto') {
            $frequency = match (true) {
                $days <= 45 => 'daily',
                $months <= 60 => 'monthly',
                default => 'yearly',
            };
        }
        if ($frequency === 'daily' && $days > 366) {
            throw ValidationException::withMessages(['frequency' => 'Para más de 366 días elige frecuencia automática, mensual o anual.']);
        }
        if ($frequency === 'monthly' && $months > 120) {
            throw ValidationException::withMessages(['frequency' => 'Para más de 120 meses elige frecuencia anual o automática.']);
        }

        $period = new NetWorthPeriod($from, $through, $frequency);
        $dates = collect($period->cutoffs())->keyBy(fn ($date) => $date->toDateString());
        $selected ??= $through->toDateString();
        if (! $dates->has($selected)) {
            throw ValidationException::withMessages(['date' => 'Elige una fecha de cierre de este intervalo.']);
        }

        $closing = $dates[$selected];
        $bases = [
            'Variación mensual' => $closing->startOfMonth()->subDay()->toDateString(),
            'Variación anual' => $closing->startOfYear()->subDay()->toDateString(),
        ];
        // Una sola lectura incluye los dos cierres de referencia, incluso fuera del intervalo.
        // Las series anuales necesitan el cierre de noviembre para el cambio de diciembre.
        $source = new NetWorthPeriod(
            $from->min($closing->startOfYear()->subDay()), $through, $frequency === 'yearly' ? 'monthly' : $frequency,
        );
        $history = $this->history->handle($project, $viewer, $source, $archived, $selected);
        $detail = $history['detail'];
        $changes = [];
        foreach ($bases as $label => $date) {
            $base = $history['timeline'][$date];
            $changes[$label] = [
                'date' => $date,
                'status' => $base['status'],
                'amount' => $detail['net_cents'] !== null && $base['net_cents'] !== null
                    ? $detail['net_cents'] - $base['net_cents'] : null,
            ];
        }

        $timeline = $history['timeline']->only($dates->keys()->all());
        $complete = $timeline->where('status', 'complete');
        $extremes = [
            'Máximo' => $complete->firstWhere('net_cents', $complete->max('net_cents')),
            'Mínimo' => $complete->firstWhere('net_cents', $complete->min('net_cents')),
        ];
        $chart = NetWorthChart::build($timeline);

        return compact('frequency', 'timeline', 'selected', 'detail', 'changes', 'extremes', 'chart');
    }
}
