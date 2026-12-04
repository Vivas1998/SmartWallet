<?php

declare(strict_types=1);

namespace App\Services\Loans;

use App\Models\Loan;
use Carbon\CarbonImmutable;

final class Amortization
{
    // TIN in thousandths of a percentage point. Round each monthly posting to cents.
    public function interest(int $balance, int $rate): int
    {
        return intdiv($balance * $rate + 600000, 1200000);
    }

    public function instalment(int $balance, int $rate, int $months): int
    {
        if (! $balance || ! $months) {
            return 0;
        }
        $r = $rate / 1200000;
        $payment = $rate ? $balance * $r / -expm1(-$months * log1p($r)) : $balance / $months;

        return max($this->interest($balance, $rate) + 1, (int) round($payment));
    }

    public function advance(CarbonImmutable $date, int $day): CarbonImmutable
    {
        $next = $date->startOfMonth()->addMonth();

        return $next->day(min($day, $next->daysInMonth));
    }

    public function split(int $balance, int $rate, int $payment, int $months): array
    {
        $interest = $this->interest($balance, $rate);
        $capital = $months === 1 ? $balance : min($balance, max(1, $payment - $interest));

        return ['capital' => $capital, 'interest' => $interest, 'amount' => $capital + $interest];
    }

    /**
     * Offset zero is an extra payment now, before any future interest.
     * Offset N applies it immediately after instalment N. Every zero means once.
     * All scenarios use the same cent rounding and final adjustment as real payments.
     */
    public function plan(Loan $loan, int $extra = 0, string $strategy = 'term', int $offset = 0, int $every = 0): array
    {
        $balance = $loan->remaining_cents;
        $payment = $loan->instalment_cents;
        $date = $loan->next_on;
        $interest = $fees = $advanced = 0;
        $rows = [];
        for ($i = 0; $balance > 0 && $i <= $loan->months; $i++) {
            if ($i > 0) {
                $row = $this->split($balance, $loan->rate_milli, $payment, $loan->months - $i + 1);
                $interest += $row['interest'];
                $balance -= $row['capital'];
                $dateOfPayment = $date;
                $date = $this->advance($date, $loan->anchor_day);
            }
            $advance = $fee = 0;
            if ($balance && $extra && ($i === $offset || ($every && $i > $offset && ($i - $offset) % $every === 0))) {
                $advance = min($balance, $extra);
                $fee = $loan->fee($advance);
                $fees += $fee;
                $advanced += $advance;
                $balance -= $advance;
                if ($strategy === 'payment') {
                    $payment = $this->instalment($balance, $loan->rate_milli, $loan->months - $i);
                }
            }
            if ($i > 0) {
                $rows[] = $row + ['date' => $dateOfPayment, 'balance' => $balance, 'extra' => $advance, 'fee' => $fee];
            }
            if (! $balance) {
                break;
            }
        }

        return ['rows' => $rows, 'months' => count($rows), 'interest' => $interest, 'fees' => $fees, 'advanced' => $advanced,
            'first' => $rows[0]['amount'] ?? 0, 'end' => $rows ? $rows[array_key_last($rows)]['date'] : null];
    }
}
