<?php

namespace App\Actions\Audit;

use App\Models\AuditLog;

final class MinimizeMovementHistory
{
    public function handle(int $projectId, int $movementId, bool $apply = true): int
    {
        $changed = 0;
        $events = AuditLog::where('project_id', $projectId)->where('subject_type', 'movement')
            ->where('subject_id', $movementId)->lazyById(100);

        foreach ($events as $event) {
            foreach (['before_values', 'after_values'] as $field) {
                $values = $event->$field;
                $event->$field = is_array($values) && isset($values['amount_cents'])
                    ? ['amount_cents' => (int) $values['amount_cents']]
                    : null;
            }
            if ($event->isDirty()) {
                $changed++;
                if ($apply) {
                    $event->save();
                }
            }
        }

        return $changed;
    }
}
