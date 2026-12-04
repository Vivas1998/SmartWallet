@extends('layouts.app')

@php
    $pageTitle = $loan->exists ? 'Configurar crédito' : 'Nuevo crédito';
@endphp
@section('title', $pageTitle)

@section('content')
    @php
        $money = fn ($cents) => number_format($cents / 100, 2, ',', '.').' €';
        $decimal = fn ($cents) => number_format($cents / 100, 2, ',', '');
        $today = now('Europe/Madrid')->toDateString();
    @endphp
    @include('loans._header')
    <div class="loans">
        @if($accounts->isEmpty() || $categories->whereNull('parent_id')->isEmpty())
            <p class="alert alert--warning">Necesitas una <a href="{{ route('financial-accounts.index',$project) }}">cuenta activa</a> y una <a href="{{ route('categories.index',$project) }}">categoría de gasto</a> para guardar un crédito.</p>
        @endif
        <form class="form loan-form" method="post" data-loan-form action="{{ $loan->exists ? route('loans.update',[$project,$loan]) : route('loans.store',$project) }}">
            @csrf
            @if($loan->exists)
                @method('patch')
                <input type="hidden" name="revision" value="{{ $loan->revision }}">
                <p class="alert alert--info">Quedan {{ $money($loan->remaining_cents) }}. Los cambios se aplican a los próximos pagos. Se conservan los importes ya registrados.</p>
            @endif
            <fieldset class="loan-form__group">
                <legend>Identificación</legend>
                <div class="loan-form__grid">
                    <label class="field">Nombre<input class="field__control" name="name" required maxlength="100" placeholder="Préstamo del coche" value="{{ old('name',$loan->name) }}"></label>
                    <label class="field">Tipo<select class="field__control" name="kind">@foreach(\App\Models\Loan::KINDS as $key=>$label)<option value="{{ $key }}" @selected(old('kind',$loan->kind ?? 'personal')===$key)>{{ $label }}</option>@endforeach</select></label>
                    <label class="field">Entidad o prestamista (opcional)<input class="field__control" name="lender" maxlength="100" value="{{ old('lender',$loan->lender) }}"></label>
                    <label class="field">Icono<select class="field__control" name="icon">@foreach(\App\Models\Loan::ICONS as $key=>$symbol)<option value="{{ $key }}" @selected(old('icon',$loan->icon ?? 'bank')===$key)>{{ $symbol }} {{ ['home'=>'Casa','car'=>'Coche','bag'=>'Compra','family'=>'Familia','bank'=>'Banco','other'=>'Rombo'][$key] }}</option>@endforeach</select></label>
                    <label class="field">Color<input class="field__control" type="color" name="color" value="{{ old('color',$loan->color ?? '#147d68') }}"></label>
                    <label class="field">Descripción (opcional)<textarea class="field__control" name="notes" maxlength="3000">{{ old('notes',$loan->notes) }}</textarea></label>
                </div>
            </fieldset>
            @unless($loan->exists)
                <fieldset class="loan-form__group">
                    <legend>Punto de partida</legend>
                    <div class="loan-form__grid">
                        <label class="field">Situación<select class="field__control" name="origin"><option value="existing">Ya lo estoy pagando</option><option value="new" @selected(old('origin')==='new')>Acabo de contratarlo</option></select></label>
                        <label class="field">Fecha de contratación<input class="field__control" type="date" name="started_on" max="{{ $today }}" value="{{ old('started_on',$today) }}" required></label>
                        <label class="field">Capital inicial (€)<input class="field__control" name="original" inputmode="decimal" value="{{ old('original') }}" required></label>
                        <label class="field" data-origin="existing">Capital pendiente hoy (€)<input class="field__control" name="opening" inputmode="decimal" value="{{ old('opening') }}"></label>
                    </div>
                    <p data-origin="existing">El saldo de tus cuentas quedará intacto. Después podrás vincular recibos anteriores que ya estén descontados de esta deuda.</p>
                    <label data-origin="new"><input type="checkbox" name="fund" value="1" @checked(old('fund'))> Añadir el capital a la cuenta de pago en la fecha de contratación. Márcalo solo si el dinero llegó a la cuenta y aún no figura en su saldo. Quedará fuera de los ingresos.</label>
                </fieldset>
            @endunless
            <fieldset class="loan-form__group">
                <legend>Cuotas mensuales</legend>
                <div class="loan-form__grid">
                    <label class="field">Tipo de interés<select class="field__control" name="rate_type"><option value="fixed">Fijo</option><option value="variable" @selected(old('rate_type',$loan->rate_type)==='variable')>Variable con revisión manual</option></select></label>
                    <label class="field">TIN anual (%)<input class="field__control" name="rate" inputmode="decimal" required value="{{ old('rate',str_replace('.',',',(string)($loan->rate_milli/1000))) }}"></label>
                    <label class="field">Meses pendientes<input class="field__control" type="number" min="1" max="600" name="months" required value="{{ old('months',$loan->months) }}"></label>
                    <label class="field">Próximo vencimiento<input class="field__control" type="date" name="next_on" required value="{{ old('next_on',$loan->next_on?->toDateString()) }}"></label>
                    <label class="field">Cuota del banco (€), opcional<input class="field__control" inputmode="decimal" name="custom_payment" value="{{ old('custom_payment') }}" placeholder="Calcular automáticamente"></label>
                    <div class="field">Cuota estimada<output class="loan-card__amount" data-estimate data-balance="{{ $loan->remaining_cents }}" data-payment="{{ $loan->instalment_cents }}" data-months="{{ $loan->months }}" data-rate="{{ $loan->rate_milli }}">Al guardar</output></div>
                </div>
                <p>Se aplica el sistema francés. La última cuota ajusta el saldo pendiente. Si el tipo cambia, actualiza el TIN aquí antes del siguiente recibo. Se mantendrá la cuota actual si conservas tipo y plazo.</p>
                <div class="loan-form__grid">
                    <label class="field">Comisión por amortización<select class="field__control" name="fee_type"><option value="percent">Porcentaje del capital (%)</option><option value="fixed" @selected(old('fee_type',$loan->fixed_fee_cents?'fixed':'percent')==='fixed')>Importe fijo (€)</option></select></label>
                    <label class="field">Valor de la comisión<input class="field__control" inputmode="decimal" name="fee" value="{{ old('fee',$loan->fixed_fee_cents ? $decimal($loan->fixed_fee_cents) : str_replace('.',',',(string)($loan->fee_milli/1000))) }}"></label>
                </div>
            </fieldset>
            <fieldset class="loan-form__group">
                <legend>Cuenta y presupuesto</legend>
                <div class="loan-form__grid">
                    <label class="field">Cuenta de pago<select class="field__control" name="financial_account_id" required>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('financial_account_id',$loan->financial_account_id)==$account->id)>{{ $account->name }}</option>@endforeach</select></label>
                    <label class="field">Categoría<select class="field__control" name="category_id" required><option value="">Selecciona una categoría</option>@foreach($categories->whereNull('parent_id') as $category)<option value="{{ $category->id }}" @selected(old('category_id',$loan->category_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></label>
                    <label class="field">Subcategoría<select class="field__control" name="subcategory_id"><option value="">Sin subcategoría</option>@foreach($categories->whereNotNull('parent_id') as $category)<option data-parent="{{ $category->parent_id }}" value="{{ $category->id }}" @selected(old('subcategory_id',$loan->subcategory_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></label>
                    <label class="field">Importe incluido en gastos y presupuesto<select class="field__control" name="budget_mode">@foreach(\App\Models\Loan::MODES as $key=>$label)<option value="{{ $key }}" @selected(old('budget_mode',$loan->budget_mode ?? 'full')===$key)>{{ $label }}</option>@endforeach</select></label>
                </div>
                <input type="hidden" name="automatic" value="0">
                <label><input name="automatic" type="checkbox" value="1" @checked(old('automatic',$loan->automatic))> Registrar automáticamente las cuotas al vencer, incluidas las atrasadas.</label>
                <p>Sin marcar, confirmarás cada recibo desde Créditos. Si ya tienes un gasto recurrente para este préstamo, pausa la serie antes de automatizar los pagos.</p>
            </fieldset>
            <button class="button button--primary" type="submit">Guardar crédito</button>
        </form>
    </div>
@endsection
