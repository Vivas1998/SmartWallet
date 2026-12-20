<?php

use App\Actions\Audit\MinimizeMovementHistory;
use App\Actions\Audit\RecordProjectAudit;
use App\Actions\Budgets\GenerateDueBudgetFunds;
use App\Actions\Loans\GenerateDueLoans;
use App\Actions\Movements\ProjectTransfers;
use App\Actions\Recurrences\GenerateDueRecurrences;
use App\Models\AuditLog;
use App\Models\Movement;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('smartwallet:environment', function () {
    $connection = (string) config('database.default');
    $database = (string) DB::scalar('SELECT DATABASE()');

    $this->table(['Dato', 'Valor'], [
        ['Entorno', app()->environment()],
        ['Conexión', $connection],
        ['Servidor', config("database.connections.{$connection}.host")],
        ['Base de datos', $database],
    ]);
})->purpose('Muestra el entorno y la base activa sin revelar credenciales');

Artisan::command('smartwallet:purge-trash', function (RecordProjectAudit $audit) {
    $purged = 0;
    Movement::where('transfer_side', 'sent')->where('purge_at', '<=', now())
        ->eachById(function (Movement $movement) use (&$purged): void {
            $purged += app(ProjectTransfers::class)->change($movement, null, 'purged');
        });
    Movement::query()
        ->whereNull('transfer_pair')
        ->with('project')
        ->whereNotNull('trashed_at')
        ->where('purge_at', '<=', now())
        ->orderByRaw('original_movement_id is null')
        ->orderBy('purge_at')
        ->limit(500)->get()->each(function (Movement $movement) use ($audit, &$purged): void {
            DB::transaction(function () use ($movement, $audit, &$purged): void {
                $movement = Movement::whereKey($movement->id)->whereNotNull('trashed_at')
                    ->where('purge_at', '<=', now())->lockForUpdate()->first();
                if (! $movement) {
                    return;
                }
                $audit->handle($movement->project, null, 'movement', $movement->id, 'purged', $movement->auditSnapshot(), null);
                $movement->delete();
                $purged++;
            });
        });

    $this->info($purged.' movimiento(s) eliminado(s) definitivamente.');
})->purpose('Elimina de forma definitiva los movimientos que llevan 30 días en la papelera');

Artisan::command('smartwallet:minimize-history {--apply}', function (MinimizeMovementHistory $minimize) {
    $apply = (bool) $this->option('apply');
    $count = 0;
    $events = AuditLog::where('subject_type', 'movement')->where('action', 'purged')->lazyById(100);
    foreach ($events as $event) {
        $count += DB::transaction(fn () => $minimize->handle($event->project_id, $event->subject_id, $apply));
    }
    $this->info(($apply ? 'Eventos reducidos' : 'Vista previa sin cambios. Eventos que se reducirían').' = '.$count);
})->purpose('Conserva únicamente los importes en el historial de movimientos ya eliminados. Usa --apply para aplicar el cambio irreversible.');

Artisan::command('smartwallet:generate-recurrences {--recovery}', function (GenerateDueRecurrences $generate) {
    if ($this->option('recovery')) {
        cache()->put('recurrence-recovery', true, now('Europe/Madrid')->endOfDay());
    }
    $result = $generate->handle(createRecoveryNotice: cache()->has('recurrence-recovery'));
    $this->info($result['generated'].' aparición(es) recurrente(s) generada(s).');
})->purpose('Crea una sola vez cada aparición recurrente que ya ha llegado');

Artisan::command('smartwallet:generate-loans {--recovery}', function (GenerateDueLoans $generate) {
    if ($this->option('recovery')) {
        cache()->put('loan-recovery', true, now('Europe/Madrid')->endOfDay());
    }
    $this->info($generate->handle(cache()->has('loan-recovery')).' cuota(s) registrada(s).');
})->purpose('Registra las cuotas automáticas vencidas de los créditos activos');

Artisan::command('smartwallet:generate-funds {--recovery}', function (GenerateDueBudgetFunds $generate): int {
    $result = $generate->handle((bool) $this->option('recovery'));
    $this->info($result['reserved'].' cuota(s) reservada(s) y '.$result['renewed'].' ciclo(s) renovado(s).');
    if ($result['failed']) {
        $this->error($result['failed'].' fondo(s) pendientes de reintento. Revisa el registro del servidor.');

        return 1;
    }

    return 0;
})->purpose('Reserva las cuotas de fondos pendientes y renueva sus ciclos por orden');

Schedule::command('smartwallet:generate-funds')->everyMinute()->withoutOverlapping(10);
Schedule::command('smartwallet:generate-loans')->everyMinute()->withoutOverlapping();
Schedule::command('smartwallet:purge-trash')->hourly()->withoutOverlapping();
Schedule::command('smartwallet:generate-recurrences')->everyMinute()->withoutOverlapping();

Schedule::command('auth:clear-resets')->hourly();
