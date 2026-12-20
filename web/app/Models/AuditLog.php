<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id', 'actor_user_id', 'subject_type', 'subject_id', 'action', 'before_values', 'after_values', 'created_at',
])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'instalment' => 'Pago de cuota',
            'extra' => 'Amortización anticipada',
            'history' => 'Vinculación histórica',
            'undo' => 'Anulación de pago',
            'created' => 'Creación',
            'generated' => 'Generación automática',
            'updated' => 'Modificación',
            'batch_updated' => 'Edición en lote',
            'unlinked' => 'Desvinculación',
            'updated_from_original' => 'Ajuste vinculado',
            'trashed' => 'Envío a papelera',
            'restored' => 'Restauración',
            'archived' => 'Archivado',
            'reactivated' => 'Reactivación',
            'merged' => 'Fusión',
            'paused' => 'Pausa',
            'resumed' => 'Reanudación',
            'next_skipped' => 'Próxima aparición omitida',
            'generation_paused' => 'Pausa automática por datos no disponibles',
            'completed' => 'Registro como realizado',
            'cancelled' => 'Cancelación',
            'purged' => 'Eliminación definitiva',
            'member_removed' => 'Retirada de acceso',
            default => ucfirst(str_replace('_', ' ', $this->action)),
        };
    }

    public function subjectLabel(): string
    {
        return match ($this->subject_type) {
            'project' => 'Proyecto',
            'movement' => 'Movimiento',
            'account' => 'Cuenta',
            'loan' => 'Crédito',
            'advance_party' => 'Persona o entidad de adelantos',
            'advance' => 'Adelanto',
            'advance_operation' => 'Operación de adelantos',
            'budget' => 'Presupuesto',
            'budget_event' => 'Evento o viaje',
            'budget_fund' => 'Fondo de presupuesto',
            'budget_fund_entry' => 'Reserva de fondo',
            'goal' => 'Objetivo',
            'transfer_series' => 'Transferencia recurrente entre proyectos',
            'recurrence' => 'Serie recurrente',
            'planned_movement' => 'Planificación',
            'tag' => 'Etiqueta',
            'custom_field' => 'Campo personalizado',
            'member' => 'Miembro',
            default => ucfirst(str_replace('_', ' ', $this->subject_type)),
        };
    }

    public function activityDescription(): string
    {
        $subject = match ($this->subject_type) {
            'project' => 'el proyecto',
            'movement' => 'un movimiento',
            'account' => 'una cuenta',
            'loan' => 'un crédito',
            'advance_party' => 'una persona o entidad de adelantos',
            'advance' => 'un adelanto',
            'advance_operation' => 'una operación de adelantos',
            'budget' => 'el presupuesto',
            'budget_event' => 'un evento o viaje',
            'budget_fund' => 'un fondo de presupuesto',
            'budget_fund_entry' => 'una operación de fondo',
            'goal' => 'un objetivo',
            'transfer_series' => 'una transferencia recurrente entre proyectos',
            'recurrence' => 'una serie recurrente',
            'planned_movement' => 'una planificación',
            'tag' => 'una etiqueta',
            'custom_field' => 'un campo personalizado',
            'member' => 'un miembro',
            default => 'un elemento',
        };

        $action = match ($this->action) {
            'created' => 'creó',
            'generated' => 'generó automáticamente',
            'updated' => 'modificó',
            'batch_updated' => 'modificó en lote',
            'unlinked' => 'desvinculó',
            'updated_from_original' => 'ajustó desde el original',
            'trashed' => 'envió a la papelera',
            'restored' => 'restauró',
            'archived' => 'archivó',
            'reactivated' => 'reactivó',
            'merged' => 'fusionó',
            'paused' => 'pausó',
            'resumed' => 'reanudó',
            'next_skipped' => 'omitió la próxima aparición de',
            'generation_paused' => 'pausó automáticamente',
            'completed' => 'registró como realizado',
            'cancelled' => 'canceló',
            'purged' => 'eliminó definitivamente',
            'member_removed' => 'retiró',
            default => strtolower($this->actionLabel()),
        };

        return $action.' '.$subject;
    }
}
