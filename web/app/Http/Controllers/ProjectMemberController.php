<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ProjectMembers\AddProjectMember;
use App\Actions\ProjectMembers\RemoveProjectMember;
use App\Actions\ProjectMembers\UpdateProjectMemberRole;
use App\Enums\ProjectRole;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectMemberController extends Controller
{
    public function index(Request $request, Project $project): View
    {
        $this->authorize('view', $project);

        $memberships = $project->activeMemberships()
            ->with($request->user()->can('viewPrivateDetails', $project) ? 'user:id,name,email' : 'user:id,name')
            ->orderByRaw('user_id = ? desc', [$project->creator_user_id])
            ->orderBy('role')
            ->orderBy('joined_at')
            ->get();

        return view('project-members.index', [
            'project' => $project,
            'memberships' => $memberships,
            'roles' => ProjectRole::assignable(),
            'showEmails' => $request->user()->can('viewPrivateDetails', $project),
            'canManage' => $request->user()->can('manageMembers', $project),
        ]);
    }

    public function store(Request $request, Project $project, AddProjectMember $add): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'role' => ['sometimes', 'required', Rule::enum(ProjectRole::class)->only(ProjectRole::assignable())],
        ]);
        $role = ProjectRole::from($validated['role'] ?? ProjectRole::Member->value);
        $member = $add->handle($project, $request->user(), $validated['email'], $role);

        return redirect()->route('project-members.index', $project)
            ->with('status', $member->user->name.' ya forma parte del proyecto como '.mb_strtolower($role->label()).'.');
    }

    public function update(Request $request, Project $project, int $membership, UpdateProjectMemberRole $update): RedirectResponse
    {
        $this->authorize('manageMembers', $project);
        $validated = $request->validate(['role' => ['required', Rule::enum(ProjectRole::class)->only(ProjectRole::assignable())]]);
        $update->handle($project, $request->user(), $membership, ProjectRole::from($validated['role']));

        return redirect()->route('project-members.index', $project)->with('status', 'Rol actualizado correctamente.');
    }

    public function destroy(Request $request, Project $project, int $membership, RemoveProjectMember $remove): RedirectResponse
    {
        $this->authorize('view', $project);
        if ($remove->handle($project, $request->user(), $membership)) {
            return redirect()->route('dashboard')->with('status', 'Has salido del proyecto. Se conserva tu atribución histórica.');
        }

        return redirect()->route('project-members.index', $project)
            ->with('status', 'Acceso retirado. Se conserva la atribución histórica de la persona.');
    }
}
