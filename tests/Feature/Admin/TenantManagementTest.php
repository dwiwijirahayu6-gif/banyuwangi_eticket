<?php

namespace Tests\Feature\Admin;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function createTenantAdmin(Tenant $tenant): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    public function test_guest_is_redirected_from_tenant_management(): void
    {
        $this->get(route('admin.tenants.index'))
            ->assertRedirect(route('login'));
    }

    public function test_tenant_admin_cannot_access_super_admin_tenant_management(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantAdmin = $this->createTenantAdmin($tenant);

        $this->actingAs($tenantAdmin)
            ->get(route('admin.tenants.index'))
            ->assertForbidden();
    }

    public function test_tenant_registration_routes_are_removed_from_admin_panel(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->get('/admin/tenants/create')
            ->assertNotFound();

        $this->actingAs($superAdmin)
            ->post('/admin/tenants', [])
            ->assertMethodNotAllowed();

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.index'))
            ->assertOk()
            ->assertSee('Tenant mendaftarkan akun dan destinasi secara mandiri.')
            ->assertDontSee('Tambah Destinasi Wisata');
    }

    public function test_tenant_detail_does_not_render_the_disabled_withdrawal_bank_section(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create();

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertDontSee('Rekening Bank Penarikan')
            ->assertDontSee('Tambah Rekening');
    }

    public function test_tenant_detail_shows_the_single_admin_and_password_reset_without_an_add_form(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create();
        $tenantAdmin = $this->createTenantAdmin($tenant);
        UserTenantRole::create([
            'user_id' => $tenantAdmin->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee($tenantAdmin->email)
            ->assertSee('Atur ulang kata sandi')
            ->assertDontSee('Tambah Admin Tenant')
            ->assertDontSee('Email Akun Terdaftar')
            ->assertDontSee('Hapus');
    }

    public function test_admin_assignment_routes_are_not_available_to_super_admin_or_tenant_admin(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create();
        $tenantAdmin = $this->createTenantAdmin($tenant);

        $this->actingAs($superAdmin)
            ->post('/admin/tenants/'.$tenant->id.'/roles', ['email' => $tenantAdmin->email])
            ->assertNotFound();

        $this->actingAs($superAdmin)
            ->delete('/admin/tenants/'.$tenant->id.'/roles/'.$tenantAdmin->id)
            ->assertNotFound();

        $this->actingAs($tenantAdmin)
            ->post('/tenant/'.$tenant->code.'/anggota', [
                'name' => 'Additional Admin',
                'email' => 'additional-admin@example.test',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'additional-admin@example.test']);
        $this->assertDatabaseCount('user_tenant_roles', 0);
    }

    public function test_tenant_can_have_only_one_direct_admin_account(): void
    {
        $tenant = Tenant::factory()->create();
        $this->createTenantAdmin($tenant);

        $this->expectException(QueryException::class);

        $this->createTenantAdmin($tenant);
    }

    public function test_tenant_can_have_multiple_field_officer_memberships(): void
    {
        $tenant = Tenant::factory()->create();
        $firstOfficer = User::factory()->create(['role' => 'field_officer']);
        $secondOfficer = User::factory()->create(['role' => 'field_officer']);
        UserTenantRole::create([
            'user_id' => $firstOfficer->id,
            'tenant_id' => $tenant->id,
            'role' => 'field_officer',
        ]);

        UserTenantRole::create([
            'user_id' => $secondOfficer->id,
            'tenant_id' => $tenant->id,
            'role' => 'field_officer',
        ]);

        $this->assertDatabaseCount('user_tenant_roles', 2);
    }

    public function test_tenant_cannot_access_another_tenant_portal(): void
    {
        $tenantA = Tenant::factory()->create(['code' => 'TEN-A', 'status' => 'active']);
        $tenantB = Tenant::factory()->create(['code' => 'TEN-B', 'status' => 'active']);
        $userA = $this->createTenantAdmin($tenantA);

        UserTenantRole::create([
            'user_id' => $userA->id,
            'tenant_id' => $tenantA->id,
            'role' => 'tenant_admin',
        ]);

        $this->actingAs($userA)
            ->get(route('tenant.dashboard', ['tenant' => $tenantA->code]))
            ->assertOk();

        $this->actingAs($userA)
            ->get(route('tenant.dashboard', ['tenant' => $tenantB->code]))
            ->assertForbidden();
    }

    public function test_super_admin_can_change_tenant_status(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create(['status' => 'active']);

        $this->actingAs($superAdmin)
            ->post(route('admin.tenants.status', $tenant), ['status' => 'inactive'])
            ->assertRedirect();
        $this->assertSame('inactive', $tenant->fresh()->status);

        $this->actingAs($superAdmin)
            ->post(route('admin.tenants.status', $tenant), ['status' => 'suspended'])
            ->assertRedirect();
        $this->assertSame('suspended', $tenant->fresh()->status);

        $this->actingAs($superAdmin)
            ->post(route('admin.tenants.status', $tenant), ['status' => 'active'])
            ->assertRedirect();
        $this->assertSame('active', $tenant->fresh()->status);
    }
}
