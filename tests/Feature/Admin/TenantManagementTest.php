<?php

namespace Tests\Feature\Admin;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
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

    public function test_tenant_cannot_access_another_tenant_portal(): void
    {
        $tenantA = Tenant::factory()->create(['code' => 'TEN-A', 'status' => 'active']);
        $tenantB = Tenant::factory()->create(['code' => 'TEN-B', 'status' => 'active']);
        $userA = $this->createTenantAdmin($tenantA);

        UserTenantRole::create([
            'user_id' => $userA->id,
            'tenant_id' => $tenantA->id,
            'role' => 'owner',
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
