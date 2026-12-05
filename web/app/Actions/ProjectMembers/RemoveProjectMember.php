<?php

declare(strict_types=1);

namespace App\Actions\ProjectMembers;

use App\Actions\Audit\RecordProjectAudit;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RemoveProjectMember
{
    public function __construct(private readonly RecordProjectAudit $audit) {}

    public function handle(Project $project, User $actor, int $id): bool
    {
        return DB::transaction(function () use ($project, $actor, $id): bool {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            $member = $project->activeMemberships()->lockForUpdate()->findOrFail($id);
            if ($member->user_id === $project->creator_user_id) {
                abort_unless($actor->id === $project->creator_user_id, 403);
                throw ValidationException::withMessages(['member' => 'El creador debe permanecer en el proyecto.']);
            }

            $leaving = $member->user_id === $actor->id;
            if ($leaving) {
                Gate::forUser($actor)->authorize('leave', $project);
            } else {
                Gate::forUser($actor)->authorize('manageParticipant', [$project, $member]);
            }

            $before = $member->auditSnapshot();
            $member->update(['removed_at' => now()]);
            $this->audit->handle($project, $actor, 'member', $id, 'member_removed', $before, $member->auditSnapshot());

            return $leaving;
        }, 3);
    }
}
