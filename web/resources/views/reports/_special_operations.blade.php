@php($specialMoney = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €')
<section class="content-section" aria-labelledby="special-operations-title">
    <div class="section-heading"><div><p class="eyebrow">Sin doble contabilización</p><h2 class="section-heading__title" id="special-operations-title">Operaciones separadas</h2></div></div>
    <div class="special-operation-grid">
        <article class="special-operation"><span aria-hidden="true">↩</span><div><small>Gasto bruto / devoluciones</small><strong>{{ $specialMoney($report['expense_gross_cents']) }} / {{ $specialMoney($report['refund_cents']) }}</strong></div></article>
        <article class="special-operation"><span aria-hidden="true">↔</span><div><small>Transferencias internas</small><strong>{{ $specialMoney($report['transfer_cents']) }}</strong></div></article>
        <article class="special-operation"><span aria-hidden="true">◆</span><div><small>Inversión: aportado / retirado</small><strong>{{ $specialMoney($report['investment_contribution_cents']) }} / {{ $specialMoney($report['investment_withdrawal_cents']) }}</strong></div></article>
        <article class="special-operation"><span aria-hidden="true">◎</span><div><small>Objetivos: aportado / retirado</small><strong>{{ $specialMoney($report['savings_contribution_cents']) }} / {{ $specialMoney($report['savings_withdrawal_cents']) }}</strong></div></article>
        @if($report['sent_cents'] || $report['received_cents'])
            <article class="special-operation"><span aria-hidden="true">↗</span><div><small>Enviado a otros proyectos</small><strong>{{ $specialMoney($report['sent_cents']) }}</strong></div></article>
            <article class="special-operation"><span aria-hidden="true">↙</span><div><small>Recibido de otros proyectos</small><strong>{{ $specialMoney($report['received_cents']) }}</strong></div></article>
        @endif
        @if($report['principal_cents'] || $report['funding_cents'])
            <article class="special-operation"><div><small>Capital devuelto / recibido</small><strong>{{ $specialMoney($report['principal_cents']) }} / {{ $specialMoney($report['funding_cents']) }}</strong></div></article>
            <article class="special-operation"><div><small>Intereses / comisiones</small><strong>{{ $specialMoney($report['interest_cents']) }} / {{ $specialMoney($report['fee_cents']) }}</strong></div></article>
            <article class="special-operation"><div><small>Créditos incluidos en gastos y presupuesto</small><strong>{{ $specialMoney($report['loan_budget_cents']) }}</strong></div></article>
        @endif
    </div>
</section>
