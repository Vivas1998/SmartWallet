<?php

declare(strict_types=1);

namespace App\Enums;

enum FinancialIndicator: string
{
    case SavingsRate = 'savings_rate';
    case InvestmentRate = 'investment_rate';
    case FixedExpenseShare = 'fixed_expense_share';
    case LoanPaymentRate = 'loan_payment_rate';
    case DailyExpense = 'daily_expense';
    case AveragePurchase = 'average_purchase';
    case MonthsCovered = 'months_covered';
    case DaysWithoutSpending = 'days_without_spending';
    case BudgetUsed = 'budget_used';
    case MonthlySavings = 'monthly_savings';

    public function label(): string
    {
        return match ($this) {
            self::SavingsRate => 'Tasa de ahorro',
            self::InvestmentRate => 'Tasa de inversión',
            self::FixedExpenseShare => 'Peso del gasto fijo',
            self::LoanPaymentRate => 'Pagos de créditos sobre ingresos',
            self::DailyExpense => 'Gasto diario',
            self::AveragePurchase => 'Importe medio por compra',
            self::MonthsCovered => 'Meses cubiertos',
            self::DaysWithoutSpending => 'Días sin gasto',
            self::BudgetUsed => 'Presupuesto consumido',
            self::MonthlySavings => 'Ahorro mensual',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SavingsRate => 'Ahorro del mes dividido por los ingresos ordinarios. Invertir dinero ahorrado no reduce el ahorro.',
            self::InvestmentRate => 'Aportaciones brutas a inversión divididas por los ingresos ordinarios. Las retiradas se muestran aparte.',
            self::FixedExpenseShare => 'Gasto fijo neto dividido por el gasto propio neto. Cada pago cuenta una vez aunque coincida con varias marcas.',
            self::LoanPaymentRate => 'Capital pagado, intereses y comisiones divididos por los ingresos ordinarios. Incluye amortizaciones y excluye la financiación recibida.',
            self::DailyExpense => 'Gasto propio neto dividido por todos los días transcurridos, incluidos los días sin compras.',
            self::AveragePurchase => 'Importe propio de las compras dividido por el número de compras. Las devoluciones se muestran aparte.',
            self::MonthsCovered => 'Dinero libre dividido por el gasto mensual medio de los seis meses naturales anteriores. Se excluyen los meses sin histórico. Un saldo libre negativo cubre cero meses.',
            self::DaysWithoutSpending => 'Días transcurridos menos días con algún gasto propio. Varios pagos el mismo día descuentan un día. Los ajustes sin fecha de pago en el mes quedan fuera.',
            self::BudgetUsed => 'Consumo dividido por el límite del mes completo. El consumo incluye el efecto de los fondos.',
            self::MonthlySavings => 'Ingresos ordinarios menos gasto propio neto. Las aportaciones y retiradas de inversión se contabilizan aparte.',
        };
    }

    /** Desgloses contables que puede abrir cada indicador. */
    public function sources(): array
    {
        $income = ['income_cents' => 'Ingresos ordinarios'];
        $expense = ['expense_cents' => 'Gasto propio neto'];

        return match ($this) {
            self::SavingsRate, self::MonthlySavings => $income + $expense + ['balance_cents' => 'Ahorro mensual'],
            self::InvestmentRate => ['investment_contribution_cents' => 'Aportaciones', 'investment_withdrawal_cents' => 'Retiradas'] + $income,
            self::FixedExpenseShare => ['fixed_cents' => 'Gasto fijo neto'] + $expense,
            self::LoanPaymentRate => ['loan_payments' => 'Total pagado'] + $income,
            self::DailyExpense => $expense,
            self::AveragePurchase => ['purchase_cents' => 'Total en compras', 'refund_cents' => 'Devoluciones'],
            self::MonthsCovered => [],
            self::DaysWithoutSpending => ['spending_days' => 'Días con gasto propio'],
            self::BudgetUsed => ['consumed_cents' => 'Consumo', 'budget_cents' => 'Límite mensual'],
        };
    }

    public function unavailableReason(array $coverage): string
    {
        return match ($this) {
            self::SavingsRate, self::InvestmentRate, self::LoanPaymentRate => 'Faltan ingresos ordinarios positivos.',
            self::AveragePurchase => 'No hubo compras con parte propia.',
            self::FixedExpenseShare => 'El gasto neto del mes no es positivo.',
            self::BudgetUsed => 'El mes no tiene un límite positivo.',
            self::MonthsCovered => match (true) {
                $coverage['liquid_cents'] === null => 'No hay cuentas líquidas seleccionadas con saldo inicial a esta fecha.',
                $coverage['average_expense_cents'] === null => 'Todavía no hay meses anteriores con histórico.',
                default => 'El gasto medio anterior no es positivo.',
            },
            default => 'No hay datos suficientes.',
        };
    }

    public function symbol(): string
    {
        return match ($this->unit()) {
            'days' => 'días',
            'hundredths_of_month' => 'meses',
            'basis_points' => '%',
            default => '€',
        };
    }

    public function format(?int $value): string
    {
        if ($value === null) {
            return '—';
        }
        if ($this === self::DaysWithoutSpending) {
            return $value.($value === 1 ? ' día' : ' días');
        }

        return number_format($value / 100, 2, ',', '.').' '.($this === self::MonthsCovered && $value === 100 ? 'mes' : $this->symbol());
    }

    public function targetInput(int $value): string
    {
        return $this === self::DaysWithoutSpending ? (string) $value : number_format($value / 100, 2, ',', '');
    }

    public function unit(): string
    {
        return match ($this) {
            self::DailyExpense, self::AveragePurchase, self::MonthlySavings => 'cents',
            self::MonthsCovered => 'hundredths_of_month',
            self::DaysWithoutSpending => 'days',
            self::SavingsRate, self::InvestmentRate, self::FixedExpenseShare,
            self::LoanPaymentRate, self::BudgetUsed => 'basis_points',
        };
    }

    public function validTarget(int $value): bool
    {
        return match ($this) {
            self::DaysWithoutSpending => $value >= 0 && $value <= 31,
            self::SavingsRate, self::MonthlySavings => true,
            default => $value >= 0,
        };
    }
}
