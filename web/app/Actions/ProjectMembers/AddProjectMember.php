<?php

declare(strict_types=1);

namespace App\Actions\ProjectMembers;

use App\Actions\Audit\RecordProjectAudit;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AddProjectMember
{
    public function __construct(private readonly RecordProjectAudit $audit) {}

    public function handle(Project $project, User $actor, string $email, ProjectRole $role): ProjectMember
    {
        return DB::transaction(function () use ($project, $actor, $email, $role): ProjectMember {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            Gate::forUser($actor)->authorize('manageMembers', $project);
            abort_unless(in_array($role, ProjectRole::assignable(), true), 403);

            $user = User::where('email_normalized', Str::lower(trim($email)))->first();
            if (! $user) {
                throw ValidationException::withMessages(['email' => 'No existe ninguna cuenta con ese correo electrónico.']);
            }

            $membership = $project->memberships()->where('user_id', $user->id)->lockForUpdate()->first();
            if ($user->id === $project->creator_user_id || ($membership && ! $membership->removed_at)) {
                throw ValidationException::withMessages(['email' => 'Esta persona ya pertenece al proyecto.']);
            }

            $before = $membership?->auditSnapshot();
            $membership ??= $project->memberships()->make(['user_id' => $user->id]);
            $membership->fill(['role' => $role, 'added_by_user_id' => $actor->id, 'joined_at' => now(), 'removed_at' => null])->save();
            $this->audit->handle($project, $actor, 'member', $membership->id, 'created', $before, $membership->auditSnapshot());

            return $membership;
        }, 3);
    }
}
