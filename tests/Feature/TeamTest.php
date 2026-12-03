<?php

namespace Codesuab\Permission\Tests\Feature;

use Codesuab\Permission\Models\Role;
use Codesuab\Permission\Models\Team;
use Codesuab\Permission\Support\TeamContext;
use Codesuab\Permission\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class TeamTest extends TestCase
{
    public function test_team_permissions_and_roles_are_strictly_isolated(): void
    {
        $owner = $this->createUser('Owner');
        $user = $this->createUser('Member');

        $teamA = Team::createTeam('Alpha', $owner->id);
        $teamB = Team::createTeam('Beta', $owner->id);

        $manager = Role::createRole('manager');
        $manager->allow('projects.view', $teamA->id);
        $manager->allow('projects.edit', $teamB->id);

        // Verify allowing on team B did not overwrite team A
        $this->assertTrue($manager->hasPermission('projects.view', $teamA->id));
        $this->assertTrue($manager->hasPermission('projects.edit', $teamB->id));
        $this->assertFalse($manager->hasPermission('projects.edit', $teamA->id));
        $this->assertFalse($manager->hasPermission('projects.view'));

        // Assign same role to user on both teams independently
        $user->assignRole('manager', $teamA->id);
        $user->assignRole('manager', $teamB->id);

        $user->givePermissionTo('billing.refund', $teamA->id);
        $user->givePermissionTo('billing.export', $teamB->id);

        // Global context must NOT receive team-scoped roles or permissions
        $this->assertFalse(app('permission')->hasRole($user, 'manager'));
        $this->assertFalse(app('permission')->check($user, 'projects.view'));
        $this->assertFalse(app('permission')->check($user, 'billing.refund'));

        // Team A context
        app('permission')->team($teamA->id);
        $this->assertTrue(app('permission')->hasRole($user, 'manager'));
        $this->assertTrue(app('permission')->check($user, 'projects.view'));
        $this->assertTrue(app('permission')->check($user, 'billing.refund'));
        $this->assertFalse(app('permission')->check($user, 'projects.edit'));
        $this->assertFalse(app('permission')->check($user, 'billing.export'));

        // Team B context
        app('permission')->team($teamB->id);
        $this->assertTrue(app('permission')->check($user, 'projects.edit'));
        $this->assertTrue(app('permission')->check($user, 'billing.export'));
        $this->assertFalse(app('permission')->check($user, 'projects.view'));
        $this->assertFalse(app('permission')->check($user, 'billing.refund'));

        app(TeamContext::class)->clear();
    }

    public function test_role_sync_permissions_with_team_id_preserves_other_teams(): void
    {
        $teamA = Team::createTeam('Team A');
        $teamB = Team::createTeam('Team B');

        $role = Role::createRole('analyst');
        $role->syncPermissions(['reports.view'], $teamA->id);
        $role->syncPermissions(['invoices.view'], $teamB->id);

        $this->assertTrue($role->hasPermission('reports.view', $teamA->id));
        $this->assertFalse($role->hasPermission('invoices.view', $teamA->id));
        $this->assertTrue($role->hasPermission('invoices.view', $teamB->id));
        $this->assertFalse($role->hasPermission('reports.view', $teamB->id));
    }

    public function test_global_permissions_inside_team_and_disable_flag(): void
    {
        $user = $this->createUser('Global User');
        $team = Team::createTeam('Acme');
        $user->givePermissionTo('profile.view'); // global

        app('permission')->team($team->id);
        $this->assertTrue(app('permission')->check($user, 'profile.view'));

        config()->set('permission.teams.global_permissions', false);
        app('permission')->clear($user);
        $this->assertFalse(app('permission')->check($user, 'profile.view'));

        app(TeamContext::class)->clear();
    }

    public function test_user_current_team_attribute_and_team_middleware(): void
    {
        $user = $this->createUser('Tenanted');
        $teamA = Team::createTeam('Org A');
        $teamB = Team::createTeam('Org B');

        $user->addToTeam($teamA);
        $user->givePermissionTo('invoices.view', $teamA->id);
        $user->givePermissionTo('invoices.delete', $teamB->id);

        $user->update(['current_team_id' => $teamA->id]);
        $this->assertTrue($user->hasPermission('invoices.view'));
        $this->assertFalse($user->hasPermission('invoices.delete'));

        Route::middleware(['permission.team:org', 'permission:invoices.view'])
            ->get('/orgs/{org}/invoices', fn () => 'ok');

        Route::get('/custom-orgs/{organization}/check', fn () => 'custom-ok')
            ->team('organization')
            ->permission('invoices.view');

        // Member of teamA succeeds
        $this->actingAs($user)
            ->get("/orgs/{$teamA->id}/invoices")
            ->assertOk()
            ->assertSee('ok');

        $this->actingAs($user)
            ->get("/custom-orgs/{$teamA->id}/check")
            ->assertOk()
            ->assertSee('custom-ok');

        // Context is cleared after middleware finishes
        $this->assertNull(app(TeamContext::class)->id());

        // Not a member of teamB -> 403
        $this->actingAs($user)
            ->get("/orgs/{$teamB->id}/invoices")
            ->assertForbidden();
    }

    public function test_team_permission_helper_restores_previous_team_context(): void
    {
        $user = $this->createUser('Helper User');
        $teamA = Team::createTeam('Team One');
        $teamB = Team::createTeam('Team Two');

        $user->givePermissionTo('items.view', $teamB->id);

        app('permission')->team($teamA->id);
        $this->actingAs($user);

        $this->assertTrue(team_permission($teamB->id, 'items.view'));
        $this->assertSame($teamA->id, app(TeamContext::class)->id());

        app(TeamContext::class)->clear();
    }
}
