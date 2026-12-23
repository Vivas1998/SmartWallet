<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\Advances\AdvanceBalances;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BuildNetWorth
{
    public function __construct(private AdvanceBalances $advances) {}

    /**
     * Leer cuentas, créditos y adelantos en la misma instantánea. Un cobro reduce
     * el pendiente al mismo tiempo que aumenta la cuenta.
     *
     * @return array<string, mixed>
     */
    public function handle(Project $project, bool $includeArchived = false, ?User $viewer = null): array
    {
        $today = CarbonImmutable::today($project->timezone ?: 'Europe/Madrid');
        $date = $today->toDateString();

        [$accounts, $loans, $pending, $includeAdvances] = DB::transaction(fn () => [
            $project->financialAccounts()
                ->withSum(['entries as entries_total' => fn ($entries) => $entries
                    ->where('project_id', $project->id)
                    ->where('occurred_on', '<=', $date)], 'signed_amount_cents')
                ->orderBy('position')->orderBy('name')->get(),
            $project->loans()->where('remaining_cents', '>', 0)
                ->where('started_on', '<=', $date)->orderBy('name')
                ->get(['id', 'name', 'remaining_cents']),
            $this->advances->outstanding($project, $today),
            $viewer && $this->advances->includedInNetWorth($project, $viewer),
        ]);

        $breakdown = new NetWorthBreakdown($date, $includeArchived);
        foreach ($accounts as $account) {
            $breakdown->account($account, $account->currentBalanceCents());
        }
        foreach ($loans as $loan) {
            $breakdown->loan($loan, $loan->remaining_cents);
        }

        return [
            'today' => $today,
            'activeAccounts' => $accounts->whereNull('archived_at'),
            ...$breakdown->result($pending, $includeAdvances),
        ];
    }
}
