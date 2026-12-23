<?php

declare(strict_types=1);

use App\Http\Controllers\AdvanceCollectionController;
use App\Http\Controllers\AdvanceController;
use App\Http\Controllers\AdvanceOperationController;
use App\Http\Controllers\AdvanceSettlementController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\BudgetEventController;
use App\Http\Controllers\BudgetFundController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\FinancialAccountController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MoneyFlowController;
use App\Http\Controllers\MonthlyClosureController;
use App\Http\Controllers\MovementBatchController;
use App\Http\Controllers\MovementController;
use App\Http\Controllers\MovementDraftController;
use App\Http\Controllers\MovementExportController;
use App\Http\Controllers\MovementFavoriteController;
use App\Http\Controllers\MovementFilterController;
use App\Http\Controllers\NetWorthController;
use App\Http\Controllers\PlannedMovementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectTransferController;
use App\Http\Controllers\RecurrenceController;
use App\Http\Controllers\RecurrenceRecoveryNoticeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavingsGoalController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TransferReimbursementController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/registro', [RegisterController::class, 'create'])->name('register');
    Route::post('/registro', [RegisterController::class, 'store'])->middleware(['throttle:5,1,register', 'throttle:identity']);

    Route::get('/acceder', [LoginController::class, 'create'])->name('login');
    Route::post('/acceder', [LoginController::class, 'store'])->middleware(['throttle:5,1,login', 'throttle:identity']);

    Route::get('/contrasena/olvidada', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/contrasena/olvidada', [PasswordResetLinkController::class, 'store'])
        ->middleware(['throttle:3,1,recovery', 'throttle:identity'])
        ->name('password.email');
    Route::get('/contrasena/restablecer/{token}', [ResetPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/contrasena/restablecer', [ResetPasswordController::class, 'store'])
        ->middleware(['throttle:5,1,reset', 'throttle:identity'])
        ->name('password.update');
});

Route::middleware(['auth', 'throttle:180,1,private'])->group(function (): void {
    Route::get('/', [ProjectController::class, 'index'])->name('dashboard');
    Route::get('/perfil', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/perfil/nombre', [ProfileController::class, 'updateName'])->name('profile.name.update');
    Route::patch('/perfil/apariencia', [ProfileController::class, 'updateTheme'])->name('profile.theme.update');
    Route::patch('/perfil/correo', [ProfileController::class, 'updateEmail'])->middleware('throttle:identity')->name('profile.email.update');
    Route::put('/perfil/contrasena', [ProfileController::class, 'updatePassword'])->middleware('throttle:identity')->name('profile.password.update');
    Route::delete('/perfil/sesiones', [ProfileController::class, 'destroyOtherSessions'])->name('profile.sessions.destroy-others');
    Route::delete('/perfil/sesiones/{sessionId}', [ProfileController::class, 'destroySession'])->name('profile.sessions.destroy');
    Route::get('/proyectos/nuevo', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/proyectos', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/proyectos/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::put('/proyectos/{project}/resumen', [ProjectController::class, 'updateDashboard'])->name('projects.dashboard.update');
    Route::get('/proyectos/{project}/configuracion', [ProjectController::class, 'settings'])->name('projects.settings');
    Route::patch('/proyectos/{project}/configuracion', [ProjectController::class, 'update'])->name('projects.update');
    Route::post('/proyectos/{project}/archivar', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::post('/proyectos/{project}/reactivar', [ProjectController::class, 'restore'])->name('projects.restore');
    Route::get('/proyectos/{project}/miembros', [ProjectMemberController::class, 'index'])
        ->name('project-members.index');
    Route::post('/proyectos/{project}/miembros', [ProjectMemberController::class, 'store'])
        ->name('project-members.store');
    Route::patch('/proyectos/{project}/miembros/{membership}', [ProjectMemberController::class, 'update'])
        ->name('project-members.update');
    Route::delete('/proyectos/{project}/miembros/{membership}', [ProjectMemberController::class, 'destroy'])
        ->name('project-members.destroy');
    Route::get('/proyectos/{project}/categorias', [CategoryController::class, 'index'])
        ->name('categories.index');
    Route::post('/proyectos/{project}/categorias', [CategoryController::class, 'store'])
        ->name('categories.store');
    Route::put('/proyectos/{project}/categorias/orden', [CategoryController::class, 'reorder'])
        ->name('categories.reorder');
    Route::get('/proyectos/{project}/categorias/{category}/editar', [CategoryController::class, 'edit'])
        ->name('categories.edit');
    Route::patch('/proyectos/{project}/categorias/{category}', [CategoryController::class, 'update'])
        ->name('categories.update');
    Route::post('/proyectos/{project}/categorias/{category}/archivar', [CategoryController::class, 'archive'])
        ->name('categories.archive');
    Route::post('/proyectos/{project}/categorias/{category}/restaurar', [CategoryController::class, 'restore'])
        ->name('categories.restore');
    Route::post('/proyectos/{project}/categorias/{category}/mover', [CategoryController::class, 'move'])
        ->name('categories.move');
    Route::get('/proyectos/{project}/presupuestos', [BudgetController::class, 'index'])
        ->name('budgets.index');
    Route::put('/proyectos/{project}/presupuestos', [BudgetController::class, 'update'])
        ->name('budgets.update');
    Route::get('/proyectos/{project}/presupuestos/cierre', [MonthlyClosureController::class, 'show'])
        ->name('budgets.closure');
    Route::post('/proyectos/{project}/presupuestos/cierre', [MonthlyClosureController::class, 'store'])
        ->name('budgets.closure.store');
    Route::post('/proyectos/{project}/presupuestos/cierre/fondo', [MonthlyClosureController::class, 'reserve'])
        ->name('budgets.closure.fund');
    Route::prefix('/proyectos/{project}/presupuestos/eventos')->whereNumber('event')->name('budgets.events.')->controller(BudgetEventController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{event}/gastos', 'payments')->name('payments');
        Route::get('/{event}/editar', 'edit')->name('edit');
        Route::patch('/{event}', 'update')->name('update');
        Route::post('/{event}/estado', 'state')->name('state');
        Route::delete('/{event}', 'destroy')->name('destroy');
    });

    Route::prefix('/proyectos/{project}/presupuestos/fondos')->whereNumber('fund')->name('budgets.funds.')->controller(BudgetFundController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{fund}/ciclos', 'history')->name('history');
        Route::post('/{fund}/reservas', 'entry')->name('entry');
        Route::post('/{fund}/traspasar', 'carry')->name('carry');
        Route::get('/{fund}/editar', 'edit')->name('edit');
        Route::patch('/{fund}', 'update')->name('update');
        Route::post('/{fund}/archivar', 'archive')->name('archive');
        Route::post('/{fund}/restaurar', 'restore')->name('restore');
        Route::delete('/{fund}', 'destroy')->name('destroy');
    });
    Route::get('/proyectos/{project}/informes/mensual', [ReportController::class, 'monthly'])
        ->middleware('throttle:20,1,financial-reports')->name('reports.monthly');
    Route::get('/proyectos/{project}/informes/anual', [ReportController::class, 'annual'])
        ->middleware('throttle:20,1,financial-reports')->name('reports.annual');
    Route::get('/proyectos/{project}/informes/comparar', [ReportController::class, 'compare'])
        ->middleware('throttle:20,1,financial-reports')->name('reports.compare');
    Route::get('/proyectos/{project}/informes/analisis-del-gasto', [ReportController::class, 'compare'])
        ->middleware('throttle:20,1,financial-reports')->name('reports.spending');
    Route::get('/proyectos/{project}/informes/detalle', [ReportController::class, 'detail'])
        ->middleware('throttle:20,1,financial-reports')->name('reports.detail');
    Route::get('/proyectos/{project}/informes/indicadores', [IndicatorController::class, 'index'])
        ->middleware('throttle:30,1,indicators')->name('reports.indicators');
    Route::put('/proyectos/{project}/informes/indicadores/preferencias', [IndicatorController::class, 'update'])
        ->middleware('throttle:10,1,indicator-preferences')->name('reports.indicators.update');
    Route::get('/proyectos/{project}/informes/donde-se-ha-ido-mi-dinero', MoneyFlowController::class)
        ->middleware('throttle:30,1,money-flow')->name('reports.money-flow');
    Route::prefix('/proyectos/{project}/creditos')->name('loans.')->controller(LoanController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{loan}', 'show')->name('show');
        Route::get('/{loan}/editar', 'edit')->name('edit');
        Route::patch('/{loan}', 'update')->name('update');
        Route::get('/{loan}/simular', 'simulate')->middleware('throttle:20,1,financial-reports')->name('simulate');
        Route::get('/{loan}/pagar', 'payment')->name('payment');
        Route::post('/{loan}/pagar', 'pay')->name('pay');
        Route::post('/{loan}/deshacer', 'undo')->name('undo');
    });

    Route::prefix('/proyectos/{project}/adelantos')->name('advances.')->controller(AdvanceController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/personas', 'store')->name('store');
        Route::get('/personas/{party}', 'show')->name('show');
        Route::patch('/personas/{party}', 'update')->name('update');
        Route::post('/personas/{party}/archivar', 'archive')->name('archive');
        Route::post('/personas/{party}/reactivar', 'restore')->name('restore');
        Route::get('/historial', [AdvanceOperationController::class, 'history'])->name('history');
        Route::get('/operaciones/{operation}/anular', [AdvanceOperationController::class, 'review'])->whereNumber('operation')->name('review');
        Route::post('/operaciones/{operation}/anular', [AdvanceOperationController::class, 'cancel'])->whereNumber('operation')->name('cancel');
        Route::get('/gastos/{advance}/compensar', [AdvanceCollectionController::class, 'create'])->whereNumber('advance')->name('collect');
        Route::post('/gastos/{advance}/compensar', [AdvanceCollectionController::class, 'store'])->whereNumber('advance')->name('collect.store');
        Route::get('/gastos/{advance}/compensar/{method}', [AdvanceSettlementController::class, 'create'])
            ->whereNumber('advance')->whereIn('method', ['aportacion', 'asumir'])->name('settle');
        Route::post('/gastos/{advance}/compensar/{method}', [AdvanceSettlementController::class, 'store'])
            ->whereNumber('advance')->whereIn('method', ['aportacion', 'asumir'])->name('settle.store');
        Route::get('/aportaciones/{contribution}/pagar', [AdvanceSettlementController::class, 'payment'])->whereNumber('contribution')->name('payment');
        Route::post('/aportaciones/{contribution}/pagar', [AdvanceSettlementController::class, 'pay'])->whereNumber('contribution')->name('payment.store');
    });
    Route::get('/proyectos/{project}/patrimonio', NetWorthController::class)->name('net-worth.show');
    Route::prefix('proyectos/{project}/simulador')->name('simulator.')->controller(SimulatorController::class)
        ->where(['scenario' => '[0-9]{1,18}'])->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nuevo', 'create')->name('create');
            Route::post('/nuevo', 'save')->name('store');
            Route::get('/comparar', 'compare')->name('compare');
            Route::get('/{scenario}', 'show')->name('show');
            Route::get('/{scenario}/editar', 'edit')->name('edit');
            Route::put('/{scenario}/editar', 'save')->name('update');
            Route::post('/{scenario}/duplicar', 'duplicate')->name('duplicate');
            Route::delete('/{scenario}', 'destroy')->name('destroy');
        });
    Route::get('/proyectos/{project}/patrimonio/evolucion', [NetWorthController::class, 'history'])->name('net-worth.history');
    Route::patch('/proyectos/{project}/patrimonio/adelantos', [NetWorthController::class, 'advances'])->name('net-worth.advances');
    Route::get('/proyectos/{project}/cuentas', [FinancialAccountController::class, 'index'])
        ->name('financial-accounts.index');
    Route::post('/proyectos/{project}/cuentas', [FinancialAccountController::class, 'store'])
        ->name('financial-accounts.store');
    Route::get('/proyectos/{project}/cuentas/{account}/editar', [FinancialAccountController::class, 'edit'])
        ->name('financial-accounts.edit');
    Route::patch('/proyectos/{project}/cuentas/{account}', [FinancialAccountController::class, 'update'])
        ->name('financial-accounts.update');
    Route::post('/proyectos/{project}/cuentas/{account}/archivar', [FinancialAccountController::class, 'archive'])
        ->name('financial-accounts.archive');
    Route::post('/proyectos/{project}/cuentas/{account}/restaurar', [FinancialAccountController::class, 'restore'])
        ->name('financial-accounts.restore');
    Route::get('/proyectos/{project}/movimientos', [MovementController::class, 'index'])
        ->name('movements.index');
    Route::prefix('/proyectos/{project}/movimientos/lote')->name('movements.batch.')
        ->middleware('can:bulkEditMovements,project')->group(function (): void {
            Route::post('/editar', [MovementBatchController::class, 'edit'])->name('edit');
            Route::post('/revisar', [MovementBatchController::class, 'preview'])->name('preview');
            Route::post('/confirmar', [MovementBatchController::class, 'confirm'])->name('confirm');
        });
    Route::get('/proyectos/{project}/movimientos/exportar', [MovementExportController::class, 'export'])
        ->middleware('throttle:20,1,financial-reports')->name('movements.export');
    Route::get('/proyectos/{project}/movimientos/nuevo', [MovementController::class, 'create'])
        ->name('movements.create');
    Route::post('/proyectos/{project}/movimientos', [MovementController::class, 'store'])
        ->name('movements.store');
    Route::prefix('/proyectos/{project}/movimientos/filtros')->name('movements.filters.')
        ->controller(MovementFilterController::class)->group(function (): void {
            Route::get('/{filter}/aplicar', 'apply')->whereNumber('filter')->name('apply');
            Route::middleware('can:manageMovementFilters,project')->group(function (): void {
                Route::get('/nuevo', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{filter}/editar', 'edit')->whereNumber('filter')->name('edit');
                Route::put('/{filter}', 'update')->whereNumber('filter')->name('update');
                Route::delete('/{filter}', 'destroy')->whereNumber('filter')->name('destroy');
            });
        });
    Route::prefix('/proyectos/{project}/movimientos/borradores')->name('movements.drafts.')
        ->middleware('can:manageMovementDrafts,project')->group(function (): void {
            Route::get('/', [MovementDraftController::class, 'index'])->name('index');
            Route::post('/', [MovementDraftController::class, 'save'])->name('store');
            Route::get('/{draft}/editar', [MovementController::class, 'create'])->whereNumber('draft')->name('edit');
            Route::post('/{draft}/guardar', [MovementDraftController::class, 'save'])->whereNumber('draft')->name('update');
            Route::post('/{draft}/confirmar', [MovementController::class, 'store'])->whereNumber('draft')->name('confirm');
            Route::delete('/{draft}', [MovementDraftController::class, 'destroy'])->whereNumber('draft')->name('destroy');
        });
    Route::prefix('/proyectos/{project}/movimientos/favoritos')->name('movements.favorites.')
        ->controller(MovementFavoriteController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::match(['get', 'post'], '/nuevo', 'create')->name('create');
            Route::post('/', 'save')->name('store');
            Route::get('/{favorite}/editar', 'edit')->whereNumber('favorite')->name('edit');
            Route::patch('/{favorite}', 'save')->whereNumber('favorite')->name('update');
            Route::delete('/{favorite}', 'destroy')->whereNumber('favorite')->name('destroy');
        });
    Route::prefix('/proyectos/{project}/transferencias-entre-proyectos')->name('project-transfers.')->controller(ProjectTransferController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('/movimientos/{movement}', 'change')->name('change');
        Route::get('/movimientos/{movement}/reembolso', [TransferReimbursementController::class, 'existing'])->name('reimbursement');
        Route::post('/reembolsos/revisar', [TransferReimbursementController::class, 'review'])->name('review');
        Route::post('/reembolsos/confirmar', [TransferReimbursementController::class, 'confirm'])->name('confirm');
        Route::patch('/series/{series}', 'series')->whereNumber('series')->name('series');
    });

    Route::get('/proyectos/{project}/movimientos/transferencia', [MovementController::class, 'createTransfer'])
        ->name('movements.transfer.create');
    Route::post('/proyectos/{project}/movimientos/transferencia', [MovementController::class, 'storeTransfer'])
        ->name('movements.transfer.store');
    Route::get('/proyectos/{project}/movimientos/{movement}/devolucion', [MovementController::class, 'createRefund'])
        ->name('movements.refund.create');
    Route::post('/proyectos/{project}/movimientos/{movement}/devolucion', [MovementController::class, 'storeRefund'])
        ->name('movements.refund.store');
    Route::get('/proyectos/{project}/movimientos/{movement}/editar', [MovementController::class, 'edit'])
        ->name('movements.edit');
    Route::patch('/proyectos/{project}/movimientos/{movement}', [MovementController::class, 'update'])
        ->name('movements.update');
    Route::delete('/proyectos/{project}/movimientos/{movement}', [MovementController::class, 'destroy'])
        ->name('movements.destroy');
    Route::get('/proyectos/{project}/papelera', [MovementController::class, 'trash'])
        ->name('movements.trash');
    Route::get('/proyectos/{project}/papelera/exportar', [MovementExportController::class, 'trash'])
        ->middleware('throttle:20,1,financial-reports')->name('movements.trash.export');
    Route::post('/proyectos/{project}/papelera/{movement}/restaurar', [MovementController::class, 'restore'])
        ->name('movements.restore');
    Route::get('/proyectos/{project}/calendario', [CalendarController::class, 'index'])
        ->name('calendar.index');
    Route::get('/proyectos/{project}/planificaciones', [PlannedMovementController::class, 'index'])
        ->name('planned-movements.index');
    Route::get('/proyectos/{project}/planificaciones/nueva', [PlannedMovementController::class, 'create'])
        ->name('planned-movements.create');
    Route::post('/proyectos/{project}/planificaciones', [PlannedMovementController::class, 'store'])
        ->name('planned-movements.store');
    Route::get('/proyectos/{project}/planificaciones/{plannedMovement}/editar', [PlannedMovementController::class, 'edit'])
        ->name('planned-movements.edit');
    Route::put('/proyectos/{project}/planificaciones/{plannedMovement}', [PlannedMovementController::class, 'update'])
        ->name('planned-movements.update');
    Route::post('/proyectos/{project}/planificaciones/{plannedMovement}/cancelar', [PlannedMovementController::class, 'cancel'])
        ->name('planned-movements.cancel');
    Route::get('/proyectos/{project}/planificaciones/{plannedMovement}/realizar', [PlannedMovementController::class, 'complete'])
        ->name('planned-movements.complete');
    Route::post('/proyectos/{project}/planificaciones/{plannedMovement}/realizar', [PlannedMovementController::class, 'storeCompletion'])
        ->name('planned-movements.complete.store');
    Route::get('/proyectos/{project}/recurrentes', [RecurrenceController::class, 'index'])
        ->name('recurrences.index');
    Route::get('/proyectos/{project}/recurrentes/nuevo', [RecurrenceController::class, 'create'])
        ->name('recurrences.create');
    Route::post('/proyectos/{project}/recurrentes', [RecurrenceController::class, 'store'])
        ->name('recurrences.store');
    Route::get('/proyectos/{project}/recurrentes/{recurrence}/editar', [RecurrenceController::class, 'edit'])
        ->name('recurrences.edit');
    Route::put('/proyectos/{project}/recurrentes/{recurrence}', [RecurrenceController::class, 'update'])
        ->name('recurrences.update');
    Route::post('/proyectos/{project}/recurrentes/{recurrence}/pausar', [RecurrenceController::class, 'pause'])
        ->name('recurrences.pause');
    Route::post('/proyectos/{project}/recurrentes/{recurrence}/reanudar', [RecurrenceController::class, 'resume'])
        ->name('recurrences.resume');
    Route::post('/proyectos/{project}/recurrentes/{recurrence}/omitir', [RecurrenceController::class, 'skip'])
        ->name('recurrences.skip');
    Route::get('/proyectos/{project}/objetivos', [SavingsGoalController::class, 'index'])
        ->name('savings-goals.index');
    Route::post('/proyectos/{project}/objetivos', [SavingsGoalController::class, 'store'])
        ->name('savings-goals.store');
    Route::get('/proyectos/{project}/objetivos/{goal}/editar', [SavingsGoalController::class, 'edit'])
        ->name('savings-goals.edit');
    Route::put('/proyectos/{project}/objetivos/{goal}', [SavingsGoalController::class, 'update'])
        ->name('savings-goals.update');
    Route::post('/proyectos/{project}/objetivos/{goal}/archivar', [SavingsGoalController::class, 'archive'])
        ->name('savings-goals.archive');
    Route::get('/proyectos/{project}/objetivos/{goal}/movimiento', [SavingsGoalController::class, 'contribute'])
        ->name('savings-goals.contribute');
    Route::post('/proyectos/{project}/avisos-recurrencia/{notice}/revisado', [RecurrenceRecoveryNoticeController::class, 'dismiss'])
        ->name('recurrence-notices.dismiss');
    Route::get('/proyectos/{project}/etiquetas', [TagController::class, 'index'])
        ->name('tags.index');
    Route::post('/proyectos/{project}/etiquetas', [TagController::class, 'store'])
        ->name('tags.store');
    Route::patch('/proyectos/{project}/etiquetas/{tag}', [TagController::class, 'update'])
        ->name('tags.update');
    Route::post('/proyectos/{project}/etiquetas/{tag}/archivar', [TagController::class, 'archive'])
        ->name('tags.archive');
    Route::post('/proyectos/{project}/etiquetas/{tag}/restaurar', [TagController::class, 'restore'])
        ->name('tags.restore');
    Route::post('/proyectos/{project}/etiquetas/{tag}/fusionar', [TagController::class, 'merge'])
        ->name('tags.merge');
    Route::get('/proyectos/{project}/campos-personalizados', [CustomFieldController::class, 'index'])
        ->name('custom-fields.index');
    Route::post('/proyectos/{project}/campos-personalizados', [CustomFieldController::class, 'store'])
        ->name('custom-fields.store');
    Route::patch('/proyectos/{project}/campos-personalizados/{customField}', [CustomFieldController::class, 'update'])
        ->name('custom-fields.update');
    Route::post('/proyectos/{project}/campos-personalizados/{customField}/archivar', [CustomFieldController::class, 'archive'])
        ->name('custom-fields.archive');
    Route::post('/proyectos/{project}/campos-personalizados/{customField}/restaurar', [CustomFieldController::class, 'restore'])
        ->name('custom-fields.restore');
    Route::post('/proyectos/{project}/campos-personalizados/{customField}/mover', [CustomFieldController::class, 'move'])
        ->name('custom-fields.move');
    Route::delete('/proyectos/{project}/campos-personalizados/{customField}', [CustomFieldController::class, 'destroy'])
        ->name('custom-fields.destroy');
    Route::get('/proyectos/{project}/auditoria', [AuditLogController::class, 'index'])
        ->name('audit-logs.index');
    Route::post('/salir', [LoginController::class, 'destroy'])->name('logout');
});
