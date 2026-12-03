<?php

namespace Codesuab\Permission\Tests\Feature;

use Codesuab\Permission\Exceptions\PermissionDeniedException;
use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Codesuab\Permission\Models\Team;
use Codesuab\Permission\Support\AclMatrix;
use Codesuab\Permission\Tests\Fixtures\Invoice;
use Codesuab\Permission\Tests\Fixtures\PostController;
use Codesuab\Permission\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class IntegrationTest extends TestCase
{
    public function test_route_macros_and_middleware_enforce_authorization(): void
    {
        Route::get('/route-can', fn () => 'ok')->can('users.view');
        Route::get('/route-perm', fn () => 'ok')->permission('users.view', 'users.edit');
        Route::get('/route-can-all', fn () => 'ok')->canAll('users.view', 'users.edit');
        Route::get('/route-role', fn () => 'ok')->role('editor', 'admin');
        Route::get('/route-role-all', fn () => 'ok')->roleAll('editor', 'auditor');
        Route::resource('posts', PostController::class)->can('posts');

        $user = $this->createUser('Route User');
        $role = Role::createRole('editor')->allow(['users.view', 'posts.view']);
        $user->assignRole('editor');

        // Unauthenticated
        $this->get('/route-perm')->assertStatus(401);
        $this->get('/route-role')->assertStatus(401);

        $this->actingAs($user);

        $this->get('/route-can')->assertOk();
        $this->get('/route-perm')->assertOk();
        $this->get('/route-can-all')->assertForbidden();
        $this->get('/route-role')->assertOk();
        $this->get('/route-role-all')->assertForbidden();
        $this->get('/posts')->assertOk();
        $this->post('/posts')->assertForbidden();
    }

    public function test_gate_and_policy_integration_including_guest_and_custom_map(): void
    {
        // Guest should return false cleanly without TypeError
        $this->assertFalse(Gate::allows('users.view'));

        config()->set('permission.policies.map', [
            Invoice::class => 'billing.invoices',
        ]);

        $user = $this->createUser('Accountant');
        $user->givePermissionTo(['billing.invoices.view', 'users.update']);

        $this->actingAs($user);

        $invoice = new Invoice();
        $this->assertTrue(Gate::allows('view', $invoice));
        $this->assertFalse(Gate::allows('delete', $invoice));
        $this->assertTrue(Gate::allows('users.update'));
        $this->assertTrue($user->can('view', $invoice));
    }

    public function test_blade_directives_render_conditionally(): void
    {
        $user = $this->createUser('Blade User');
        $role = Role::createRole('writer')->allow('articles.create');
        $user->assignRole('writer');
        $this->actingAs($user);

        $output = Blade::render(<<<'BLADE'
@permission('articles.create')yes-perm|@endpermission
@anypermission(['articles.delete', 'articles.create'])yes-any|@endanypermission
@allpermissions('articles.create', 'articles.delete')yes-all|@endallpermissions
@role('writer')yes-role|@endrole
@anyrole('admin', 'writer')yes-anyrole|@endanyrole
@allroles('writer', 'admin')yes-allroles|@endallroles
BLADE);

        $this->assertStringContainsString('yes-perm|', $output);
        $this->assertStringContainsString('yes-any|', $output);
        $this->assertStringNotContainsString('yes-all|', $output);
        $this->assertStringContainsString('yes-role|', $output);
        $this->assertStringContainsString('yes-anyrole|', $output);
        $this->assertStringNotContainsString('yes-allroles|', $output);
    }

    public function test_acl_matrix_builds_syncs_and_toggles_permissions(): void
    {
        $role = Role::createRole('support');
        Permission::ensureMany(['tickets.view', 'tickets.reply']);

        $matrix = app(AclMatrix::class);
        $matrix->sync($role, ['tickets.view']);

        $data = $matrix->build();
        $this->assertSame(['tickets.view'], $data['matrix']['support']);

        $matrix->set($role, 'tickets.reply', true);
        $this->assertEqualsCanonicalizing(['tickets.view', 'tickets.reply'], $matrix->build()['matrix']['support']);

        $matrix->set($role, 'tickets.view', false);
        $this->assertSame(['tickets.reply'], $matrix->build()['matrix']['support']);

        $team = Team::createTeam('Support Team');
        $matrix->sync($role, ['tickets.escalate'], $team->id);
        $teamMatrix = $matrix->build($team->id)['matrix']['support'];
        $this->assertEqualsCanonicalizing(['tickets.reply', 'tickets.escalate'], $teamMatrix);
        $this->assertSame(['tickets.reply'], $matrix->build()['matrix']['support']);
    }

    public function test_global_helpers_work_as_expected(): void
    {
        $user = $this->createUser('Helper Tester');
        $team = Team::createTeam('Delta', $user->id);
        Role::createRole('member')->allow('docs.read');
        $user->assignRole('member');
        $user->givePermissionTo('docs.write');

        $this->actingAs($user);

        $this->assertTrue(permission('docs.read'));
        $this->assertTrue(permission_any(['docs.delete', 'docs.write']));
        $this->assertTrue(permission_all(['docs.read', 'docs.write']));
        $this->assertTrue(role('member'));
        $this->assertSame($team->id, team($team->id)->id);

        authorize_permission('docs.read');

        $this->expectException(PermissionDeniedException::class);
        authorize_permission('docs.delete');
    }
}
