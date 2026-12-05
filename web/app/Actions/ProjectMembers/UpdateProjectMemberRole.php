<?php

declare(strict_types=1);

namespace App\Actions\ProjectMembers;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class UpdateProjectMemberRole
{
    public function __construct(private readonly RecordProjectAudit $audit) {}

    public function handle(Project $project, User $actor, int $id, ProjectRole $role): void
    {
        DB::transaction(function () use ($project, $actor, $id, $role): void {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            $member = $project->activeMemberships()->lockForUpdate()->findOrFail($id);
            if ($member->user_id === $project->creator_user_id) {
                throw ValidationException::withMessages(['role' => 'El creador debe conservar el rol de propietario.']);
            }
            Gate::forUser($actor)->authorize('manageParticipant', [$project, $member]);
            abort_unless(in_array($role, ProjectRole::assignable(), true), 403);
            if ($member->role === $role) {
                return;
            }

            $before = $member->auditSnapshot();
            $member->update(['role' => $role]);
            $this->audit->handle($project, $actor, 'member', $id, 'updated', $before, $member->auditSnapshot());
        }, 3);
    }
}
