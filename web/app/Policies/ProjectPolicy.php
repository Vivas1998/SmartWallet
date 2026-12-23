<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ProjectRole;
use App\Models\BudgetEvent;
use App\Models\BudgetFund;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $project->activeMemberships()
            ->where('user_id', $user->id)
            ->exists();
    }

    /** Toda persona con acceso, incluido el lector, puede guardar sus propios datos privados. */
    public function managePersonalPlanning(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $this->view($user, $project);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function archive(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && $project->isArchived();
    }

    public function manageMembers(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageCategories(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageBudgets(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageBudgetFunds(User $user, Project $project): bool
    {
        return $this->manageBudgets($user, $project);
    }

    public function manageBudgetEvents(User $user, Project $project): bool
    {
        return $this->manageBudgets($user, $project);
    }

    public function deleteBudgetFund(User $user, Project $project, BudgetFund $fund): bool
    {
        return $fund->project_id === $project->id && $this->manageBudgetFunds($user, $project)
            && ! $fund->hasHistory() && ! $fund->events()->exists();
    }

    public function deleteBudgetEvent(User $user, Project $project, BudgetEvent $event): bool
    {
        return $event->project_id === $project->id && $this->manageBudgetEvents($user, $project) && ! $event->hasHistory();
    }

    public function linkBudgetMovements(User $user, Project $project): bool
    {
        return $this->recordMovements($user, $project);
    }

    public function manageLoans(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageAccounts(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageRecurrences(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageSavingsGoals(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function contributeToSavingsGoals(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $this->viewPrivateDetails($user, $project);
    }

    public function createTags(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $this->viewPrivateDetails($user, $project);
    }

    public function manageTags(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function manageCustomFields(User $user, Project $project): bool
    {
        return $this->administers($user, $project) && ! $project->isArchived();
    }

    public function exportTrash(User $user, Project $project): bool
    {
        return $this->administers($user, $project);
    }

    public function manageAdvanceParties(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function recordMovements(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $this->viewPrivateDetails($user, $project);
    }

    public function manageMovementFilters(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $this->view($user, $project);
    }

    public function manageMovementFavorites(User $user, Project $project): bool
    {
        return $this->recordMovements($user, $project);
    }

    public function manageMovementDrafts(User $user, Project $project): bool
    {
        return $this->recordMovements($user, $project);
    }

    public function bulkEditMovements(User $user, Project $project): bool
    {
        return $this->recordMovements($user, $project);
    }

    public function managePlannedMovements(User $user, Project $project): bool
    {
        return $this->recordMovements($user, $project);
    }

    public function viewPrivateDetails(User $user, Project $project): bool
    {
        return $project->activeMemberships()->where('user_id', $user->id)
            ->whereIn('role', [ProjectRole::Owner, ProjectRole::Administrator, ProjectRole::Member])->exists();
    }

    public function manageParticipant(User $user, Project $project, ProjectMember $target): bool
    {
        if ($target->project_id !== $project->id || $target->removed_at || $target->user_id === $project->creator_user_id) {
            return false;
        }

        return ($target->role !== ProjectRole::Administrator || $user->id === $project->creator_user_id)
            && $this->manageMembers($user, $project);
    }

    public function leave(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $user->id !== $project->creator_user_id && $this->view($user, $project);
    }

    private function administers(User $user, Project $project): bool
    {
        return $project->activeMemberships()->where('user_id', $user->id)
            ->whereIn('role', [ProjectRole::Owner, ProjectRole::Administrator])->exists();
    }
}
