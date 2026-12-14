<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UnifiedAuthAndRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_uses_unified_registration_link_without_separate_tenant_login(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('register'))
            ->assertSee(route('home'))
            ->assertDontSee(route('register.tenant'));
    }

    public function test_customer_can_access_public_pages_and_checkout_without_logging_in(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Pantai Boom Banyuwangi',
            'slug' => 'pantai-boom-banyuwangi',
            'operating_hours' => '07:00 - 17:00 WIB',
            'operational_status' => Destination::OPERATIONAL_OPEN,
        ]);

        $this->assertGuest();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Pantai Boom Banyuwangi');

        $this->get(route('customer.home', ['destination' => $destination->slug]))
            ->assertOk();

        $this->get(route('tickets.info'))
            ->assertOk()
            ->assertSee('Pantai Boom Banyuwangi');

        $this->get(route('destinations.show', $destination))
            ->assertOk()
            ->assertSee('Pantai Boom Banyuwangi');
    }

    public function test_customer_can_register_through_unified_registration_flow(): void
    {
        $response = $this->post(route('register.store'), [
            'account_type' => 'customer',
            'name' => 'Budi Wisatawan',
            'email' => 'budi.wisatawan@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'budi.wisatawan@example.test')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_tenant_can_submit_registration_through_unified_registration_flow(): void
    {
        $response = $this->post(route('register.store'), [
            'account_type' => 'tenant',
            'name' => 'Pengelola Alas Purwo',
            'email' => 'alaspurwo@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'alaspurwo@example.test')->firstOrFail();
        $tenant = Tenant::query()->findOrFail($user->tenant_id);

        $this->assertSame('tenant_admin', $user->role);
        $this->assertSame('inactive', $tenant->status);
    }

    public function test_public_registration_cannot_assign_super_admin_or_manipulate_role(): void
    {
        $this->from(route('register'))
            ->post(route('register.store'), [
                'account_type' => 'customer',
                'role' => 'super_admin',
                'name' => 'Attacker',
                'email' => 'attacker@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('role');

        $this->from(route('register'))
            ->post(route('register.store'), [
                'account_type' => 'super_admin',
                'name' => 'Attacker Two',
                'email' => 'attacker2@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('account_type');

        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'attacker2@example.test']);
    }

    public function test_roles_redirect_to_their_respective_dashboards_and_enforce_boundaries(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $tenant = Tenant::factory()->create(['status' => 'active']);
        Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Air Terjun Lider',
            'slug' => 'air-terjun-lider',
            'operating_hours' => '08:00 - 16:00 WIB',
        ]);

        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $fieldOfficer = User::factory()->create([
            'role' => 'field_officer',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $fieldOfficer->id,
            'tenant_id' => $tenant->id,
            'role' => 'field_officer',
        ]);

        $customer = User::factory()->create([
            'role' => 'customer',
            'status' => 'active',
        ]);

        // Super Admin -> Admin Dashboard
        $this->post(route('login'), ['email' => $superAdmin->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));

        // Tenant Admin -> Tenant Dashboard
        $this->post(route('login'), ['email' => $tenantAdmin->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertRedirect(route('tenant.dashboard', ['tenant' => $tenant->code]));
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('logout'));

        // Field Officer -> Petugas Validasi Tiket
        $this->post(route('login'), ['email' => $fieldOfficer->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertRedirect(route('tenant.validasi-tiket', ['tenant' => $tenant->code]));
        $this->get(route('tenant.validasi-tiket', ['tenant' => $tenant->code]))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('logout'));

        // Customer -> Home
        $this->post(route('login'), ['email' => $customer->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertRedirect(route('home'));
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('tenant.dashboard', ['tenant' => $tenant->code]))->assertForbidden();
    }
}
