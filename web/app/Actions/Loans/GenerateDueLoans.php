<?php

declare(strict_types=1);

namespace App\Actions\Loans;

use App\Actions\Audit\RecordProjectAudit;
use App\Models\Loan;
use App\Models\RecurrenceRecoveryNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GenerateDueLoans
{
    public function handle(bool $recovery = false): int
    {
        $today = now('Europe/Madrid')->toDateString();
        $count = 0;
        Loan::query()->where('automatic', true)->where('next_on', '<=', $today)
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('next_on')->orderBy('id')->limit(20)->get()->each(function (Loan $candidate) use ($today, $recovery, &$count) {
                $count += DB::transaction(function () use ($candidate, $today, $recovery) {
                    $loan = Loan::query()->lockForUpdate()->findOrFail($candidate->id);
                    $details = [];
                    while (count($details) < 25 && $loan->automatic && $loan->next_on && $loan->next_on->toDateString() <= $today && ! $loan->project->isArchived()) {
                        try {
                            $payment = app(LoanLedger::class)->automatic($loan);
                        } catch (ValidationException $e) {
                            $before = $loan->attributesToArray();
                            $loan->update(['automatic' => false, 'attention' => collect($e->errors())->flatten()->first(), 'revision' => $loan->revision + 1]);
                            app(RecordProjectAudit::class)->handle($loan->project, null, 'loan', $loan->id, 'generation_paused', $before, $loan->attributesToArray());
                            break;
                        }
                        $details[] = ['date' => $payment->occurred_on->toDateString(), 'concept' => $payment->concept, 'amount_cents' => $payment->amount_cents];
                        $loan->refresh();
                    }
                    if ($details && ($recovery || $details[0]['date'] < $today)) {
                        RecurrenceRecoveryNotice::create(['project_id' => $loan->project_id, 'generated_count' => count($details), 'details' => $details, 'created_at' => now()]);
                    }

                    return count($details);
                }, 3);
            });

        return $count;
    }
}
