<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\ProjectMembers\RemoveProjectMember;
use App\Actions\ProjectMembers\UpdateProjectMemberRole;
use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_owner_can_add_an_existing_account_as_member(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $relative = User::factory()->create(['email' => 'Familiar@Example.com']);

        $response = $this->actingAs($owner)->post(route('project-members.store', $project), [
            'email' => ' familiar@example.com ',
        ]);

        $response->assertRedirect(route('project-members.index', $project));
        $this->assertDatabaseHas('project_members', [
            'project_id' => $project->id,
            'user_id' => $relative->id,
            'role' => ProjectRole::Member->value,
            'added_by_user_id' => $owner->id,
            'removed_at' => null,
        ]);
    }

    public function test_only_an_existing_account_can_be_added_and_duplicates_are_rejected(): void
    {
        [$project, $owner] = $this->projectWithOwner();

        $this->actingAs($owner)
            ->post(route('project-members.store', $project), ['email' => 'nadie@example.com'])
            ->assertSessionHasErrors('email');

        $this->actingAs($owner)
            ->post(route('project-members.store', $project), ['email' => $owner->email])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('project_members', 1);
    }

    public function test_a_removed_person_is_reactivated_as_member_using_the_same_membership(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $relative = User::factory()->create();
        $membership = ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $relative->id,
            'role' => ProjectRole::Administrator,
            'added_by_user_id' => $owner->id,
            'joined_at' => now()->subMonth(),
            'removed_at' => now()->subWeek(),
        ]);

        $this->actingAs($owner)->post(route('project-members.store', $project), [
            'email' => $relative->email,
        ])->assertRedirect(route('project-members.index', $project));

        $membership->refresh();

        $this->assertSame(ProjectRole::Member, $membership->role);
        $this->assertNull($membership->removed_at);
        $this->assertSame($owner->id, $membership->added_by_user_id);
        $this->assertDatabaseCount('project_members', 2);
    }

    public function test_a_member_can_view_people_but_cannot_manage_them(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $member = User::factory()->create();
        $membership = $this->addMembership($project, $member, $owner, ProjectRole::Member);
        $candidate = User::factory()->create();

        $this->actingAs($member)
            ->get(route('project-members.index', $project))
            ->assertOk()
            ->assertSee($owner->name)
            ->assertSee($member->name);

        $this->actingAs($member)
            ->post(route('project-members.store', $project), ['email' => $candidate->email])
            ->assertForbidden();

        $this->actingAs($member)
            ->patch(route('project-members.update', [$project, $membership]), ['role' => 'owner'])
            ->assertForbidden();

        $this->actingAs($member)
            ->delete(route('project-members.destroy', [$project, $project->memberships()->where('user_id', $owner->id)->sole()]))
            ->assertForbidden();
    }

    public function test_the_project_creator_cannot_be_demoted_or_removed(): void
    {
        [$project, $creator] = $this->projectWithOwner();
        $creatorMembership = $project->memberships()->where('user_id', $creator->id)->sole();

        $this->actingAs($creator)
            ->patch(route('project-members.update', [$project, $creatorMembership]), ['role' => 'member'])
            ->assertSessionHasErrors('role');

        $this->actingAs($creator)
            ->delete(route('project-members.destroy', [$project, $creatorMembership]))
            ->assertSessionHasErrors('member');

        $creatorMembership->refresh();
        $this->assertSame(ProjectRole::Owner, $creatorMembership->role);
        $this->assertNull($creatorMembership->removed_at);
    }

    public function test_an_owner_can_promote_demote_and_remove_another_person(): void
    {
        [$project, $creator] = $this->projectWithOwner();
        $relative = User::factory()->create();
        $membership = $this->addMembership($project, $relative, $creator, ProjectRole::Member);

        $this->actingAs($creator)
            ->patch(route('project-members.update', [$project, $membership]), ['role' => 'administrator'])
            ->assertRedirect(route('project-members.index', $project));
        $this->assertSame(ProjectRole::Administrator, $membership->refresh()->role);

        $this->actingAs($creator)
            ->patch(route('project-members.update', [$project, $membership]), ['role' => 'member'])
            ->assertRedirect(route('project-members.index', $project));
        $this->assertSame(ProjectRole::Member, $membership->refresh()->role);

        $this->actingAs($creator)
            ->delete(route('project-members.destroy', [$project, $membership]))
            ->assertRedirect(route('project-members.index', $project));
        $this->assertNotNull($membership->refresh()->removed_at);
    }

    public function test_administrator_can_promote_but_only_the_creator_can_demote_or_remove_an_administrator(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $admin = User::factory()->create();
        $peer = User::factory()->create();
        $adminMembership = $this->addMembership($project, $admin, $owner, ProjectRole::Administrator);
        $this->actingAs($admin)->post(route('project-members.store', $project), [
            'email' => $peer->email, 'role' => 'reader',
        ])->assertSessionHasNoErrors();
        $membership = $project->memberships()->where('user_id', $peer->id)->sole();
        $this->assertSame(ProjectRole::Reader, $membership->role);
        $update = route('project-members.update', [$project, $membership]);
        $remove = route('project-members.destroy', [$project, $membership]);
        $this->patch($update, ['role' => 'administrator'])->assertSessionHasNoErrors();
        $audit = $project->auditLogs()->where('action', 'updated')->sole();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertNotNull($audit->created_at);
        $this->assertSame('reader', $audit->before_values['role']);
        $this->assertSame('administrator', $audit->after_values['role']);
        $this->get(route('project-members.index', $project))->assertOk()->assertSee('Administrador')
            ->assertDontSee('id="role-'.$membership->id.'"', false);
        $this->patch($update, ['role' => 'member'])->assertForbidden();
        $this->delete($remove)->assertForbidden();
        $this->patch(route('project-members.update', [$project, $adminMembership]), ['role' => 'reader'])->assertForbidden();
        $this->actingAs($owner)->delete($remove)->assertRedirect();
        $this->assertNotNull($membership->fresh()->removed_at);
        $this->assertFalse($peer->can('view', $project));
    }

    public function test_owner_is_reserved_even_when_role_requests_are_forged(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $other = User::factory()->create();
        $this->actingAs($owner)->post(route('project-members.store', $project), [
            'email' => $other->email, 'role' => 'owner',
        ])->assertSessionHasErrors('role');
        $member = $this->addMembership($project, $other, $owner, ProjectRole::Member);
        $this->patch(route('project-members.update', [$project, $member]), ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->assertSame(ProjectRole::Member, $member->fresh()->role);
        $this->assertSame(1, $project->activeMemberships()->where('role', 'owner')->count());
        [$foreign, $creator] = $this->projectWithOwner();
        $foreignMember = $this->addMembership($foreign, $other, $creator, ProjectRole::Member);
        $this->patch(route('project-members.update', [$project, $foreignMember]), ['role' => 'reader'])->assertNotFound();
        $this->delete(route('project-members.destroy', [$project, $foreignMember]))->assertNotFound();
    }

    public function test_reader_sees_finances_but_not_emails_history_exports_trash_or_write_controls(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $reader = User::factory()->create();
        $this->actingAs($owner)->post(route('project-members.store', $project), [
            'email' => $reader->email, 'role' => 'reader',
        ])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('dashboard'))->assertOk()->assertSee('Lector')
            ->assertDontSee(route('audit-logs.index', $project))->assertViewHas('recentActivities', fn ($logs) => $logs->isEmpty());
        $this->get(route('project-members.index', $project))->assertOk()->assertSee($owner->name)
            ->assertDontSee($owner->email)->assertSee('Salir del proyecto')->assertDontSee('Guardar rol');
        foreach (['projects.show', 'projects.settings', 'movements.index', 'budgets.index', 'reports.monthly',
            'reports.annual', 'net-worth.show', 'loans.index', 'calendar.index', 'financial-accounts.index',
            'recurrences.index', 'savings-goals.index', 'project-transfers.index', 'planned-movements.index',
            'categories.index', 'custom-fields.index', 'tags.index'] as $route) {
            $this->get(route($route, $project))->assertOk()
                ->assertDontSee(route('audit-logs.index', $project))
                ->assertDontSee(route('movements.trash', $project))
                ->assertDontSee('Exportar todo el proyecto');
        }
        $this->assertSame(0, $project->monthlyBudgets()->count());
        foreach (['audit-logs.index', 'movements.trash', 'movements.trash.export', 'movements.export',
            'movements.create', 'movements.transfer.create', 'recurrences.create', 'planned-movements.create', 'loans.create'] as $route) {
            $this->get(route($route, $project))->assertForbidden();
        }
        foreach (['movements.store', 'tags.store', 'project-transfers.store', 'project-members.store', 'loans.store'] as $route) {
            $this->post(route($route, $project))->assertForbidden();
        }
        $this->get(route('projects.create'))->assertOk();
    }

    public function test_role_changes_apply_to_the_next_request_in_the_same_session(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $user = User::factory()->create();
        $membership = $this->addMembership($project, $user, $owner, ProjectRole::Administrator);
        $this->actingAs($user)->get(route('recurrences.create', $project))->assertOk();
        app(UpdateProjectMemberRole::class)->handle($project, $owner, $membership->id, ProjectRole::Reader);
        $this->get(route('recurrences.create', $project))->assertForbidden();
        $this->post(route('movements.store', $project))->assertForbidden();
        $this->get(route('projects.show', $project))->assertOk();
        app(RemoveProjectMember::class)->handle($project, $owner, $membership->id);
        $this->get(route('projects.show', $project))->assertForbidden();
    }

    public function test_every_non_creator_can_leave_an_active_project_and_keeps_historical_attribution(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        foreach (ProjectRole::assignable() as $role) {
            $user = User::factory()->create();
            $membership = $this->addMembership($project, $user, $owner, $role);
            $url = route('project-members.destroy', [$project, $membership]);
            $project->update(['archived_at' => now()]);
            $this->actingAs($user)->delete($url)->assertForbidden();
            $project->update(['archived_at' => null]);
            $this->delete($url)->assertRedirect(route('dashboard'));
            $this->assertNotNull($membership->fresh()->removed_at);
            $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $user->id, 'subject_id' => $membership->id, 'action' => 'member_removed']);
            $this->get(route('projects.show', $project))->assertForbidden();
        }
    }

    public function test_reader_can_read_active_notes_and_cannot_recover_private_details_from_other_pages(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        $reader = User::factory()->create();
        $this->addMembership($project, $reader, $owner, ProjectRole::Reader);
        $account = $project->financialAccounts()->create(['name' => 'Banco', 'type' => 'checking',
            'initial_balance_date' => now()->subMonth()->toDateString(), 'initial_balance_cents' => 0, 'created_by_user_id' => $owner->id]);
        foreach ([false, true] as $trashed) {
            $project->movements()->create([
                'type' => 'income', 'concept' => $trashed ? 'Retirado privado' : 'Aportación visible',
                'notes' => $trashed ? 'Nota retirada' : 'Nota de la aportación',
                'occurred_on' => now('Europe/Madrid')->toDateString(), 'amount_cents' => 10000,
                'financial_account_id' => $account->id, 'created_by_user_id' => $owner->id, 'updated_by_user_id' => $owner->id,
                'trashed_at' => $trashed ? now() : null,
            ]);
        }
        $this->actingAs($reader)->get(route('movements.index', $project))->assertOk()
            ->assertSee('Nota de la aportación')->assertDontSee('Nota retirada')->assertDontSee('Retirado privado');
        $this->get(route('projects.show', $project))->assertOk()->assertDontSee('Retirado privado');
    }

    public function test_project_permissions_follow_the_four_role_matrix(): void
    {
        [$project, $owner] = $this->projectWithOwner();
        foreach (ProjectRole::cases() as $role) {
            $user = $owner;
            if ($role !== ProjectRole::Owner) {
                $user = User::factory()->create();
                $this->addMembership($project, $user, $owner, $role);
            }
            $admin = in_array($role, [ProjectRole::Owner, ProjectRole::Administrator], true);
            $this->assertTrue($user->can('view', $project));
            foreach (['update', 'archive', 'manageMembers', 'manageCategories', 'manageBudgets', 'manageLoans', 'manageAccounts',
                'manageRecurrences', 'manageSavingsGoals', 'manageTags', 'manageCustomFields', 'exportTrash'] as $ability) {
                $this->assertSame($admin, $user->can($ability, $project), $role->value.' '.$ability);
            }
            foreach (['recordMovements', 'managePlannedMovements', 'contributeToSavingsGoals', 'createTags', 'viewPrivateDetails'] as $ability) {
                $this->assertSame($role !== ProjectRole::Reader, $user->can($ability, $project), $role->value.' '.$ability);
            }
            $project->update(['archived_at' => now()]);
            $this->assertTrue($user->can('view', $project));
            $this->assertFalse($user->can('recordMovements', $project));
            $this->assertFalse($user->can('manageMembers', $project));
            $this->assertSame($admin, $user->can('restore', $project));
            $project->update(['archived_at' => null]);
        }
    }

    /**
     * @return array{Project, User}
     */
    private function projectWithOwner(): array
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'creator')->create();

        $this->addMembership($project, $owner, $owner, ProjectRole::Owner);

        return [$project, $owner];
    }

    private function addMembership(
        Project $project,
        User $user,
        User $actor,
        ProjectRole $role,
    ): ProjectMember {
        return ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $user->id,
            'role' => $role,
            'added_by_user_id' => $actor->id,
            'joined_at' => now(),
        ]);
    }
}
