<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_provision_a_user_with_an_isolated_workspace(): void
    {
        $this->seed(AdminUserSeeder::class);
        $admin = User::where('email', 'admin@open9.dev')->sole();
        $this->actingAs($admin)->post(route('crm-users.store'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-1234', 'password_confirmation' => 'secret-1234',
            'role' => 'super-admin', 'current_team_id' => $admin->current_team_id,
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'ana@example.com')->sole();
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($user->hasExactRoles(['crm-user']));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->ownsTeam($user->currentTeam));
        $this->assertNotEquals($admin->current_team_id, $user->current_team_id);
        $this->actingAs($user)->get(route('dashboard', $user->currentTeam->slug))->assertOk();
        $this->get(route('dashboard', $admin->currentTeam->slug))->assertForbidden();
        $this->getJson(route('clients.index', $admin->currentTeam->slug))->assertForbidden();
        $this->get(route('crm-users.index'))->assertForbidden();
        $this->get(route('teams.administration'))->assertForbidden();
        $this->post(route('crm-users.store'), ['name' => 'Otro'])->assertForbidden();
        $this->post(route('teams.store'), ['name' => 'Otro'])->assertForbidden();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_administration_has_separate_user_and_team_pages(): void
    {
        $this->seed(AdminUserSeeder::class);
        $admin = User::where('email', 'admin@open9.dev')->sole();
        User::factory()->create();

        $this->actingAs($admin)
            ->get(route('dashboard', $admin->currentTeam->slug))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->missing('adminUsers')
                ->missing('adminTeams'));

        $this->get(route('crm-users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('administration/Users')
                ->has('users', 2)
                ->where('users.1.email', 'admin@open9.dev')
                ->where('users.1.roles.0', 'super-admin'));

        $this->get(route('teams.administration'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('administration/Teams')
                ->has('teams', 2)
                ->where('teams.0.can_view', false)
                ->where('teams.1.can_view', true)
                ->where('teams.1.owner_name', 'Administrador'));
    }

    public function test_super_admin_can_reset_a_user_password_from_administration(): void
    {
        $this->seed(AdminUserSeeder::class);
        $admin = User::where('email', 'admin@open9.dev')->sole();

        $this->actingAs($admin)->post(route('crm-users.store'), [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'secret-1234',
            'password_confirmation' => 'secret-1234',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'ana@example.com')->sole();

        $this->put(route('crm-users.password', $user), [
            'password' => 'nueva-clave-5678',
            'password_confirmation' => 'nueva-clave-5678',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue(password_verify('nueva-clave-5678', $user->fresh()->password));

        $this->actingAs($user)
            ->put(route('crm-users.password', $admin), [
                'password' => 'no-permitido',
                'password_confirmation' => 'no-permitido',
            ])
            ->assertForbidden();
    }
}
