<label class="field">Intereses (€)<input class="field__control" inputmode="decimal" name="interest" required value="{{ old('interest',$extra?'0,00':($history?'':$decimal($next['interest']))) }}"></label>
<label class="field">Comisión (€)<input class="field__control" inputmode="decimal" name="fee" value="{{ old('fee',$extra && !$link?'':'0,00') }}" placeholder="Automática"></label>
@if($extra)
    <label class="field">Si queda deuda<select class="field__control" name="strategy">
        <option value="term">Reducir plazo y mantener cuota</option>
        <option value="payment" @selected(old('strategy',request('strategy'))==='payment')>Reducir cuota y mantener plazo</option>
    </select></label>
    <label><input type="checkbox" name="include_capital" value="1" @checked(old('include_capital'))> Incluir también el capital en el presupuesto. Los intereses y comisiones siempre cuentan en una amortización anticipada.</label>
@endif
