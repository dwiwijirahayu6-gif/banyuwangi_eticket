<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminTenantPasswordControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_reset_form_without_exposing_existing_password_hash(): void
    {
        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('Atur ulang kata sandi')
            ->assertDontSee($tenantAdmin->password);
    }

    public function test_super_admin_can_reset_a_tenant_admin_password_without_logging_the_secret(): void
    {
        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $newPassword = 'StrongPassword#2026';
        $oldPasswordHash = $tenantAdmin->password;

        $this->actingAs($superAdmin)
            ->put(route('admin.tenants.users.password.update', [$tenant, $tenantAdmin]), [
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('admin.tenants.edit', $tenant))
            ->assertSessionHas('status');

        $updatedTenantAdmin = $tenantAdmin->fresh();
        $this->assertNotSame($oldPasswordHash, $updatedTenantAdmin->password);
        $this->assertTrue(Hash::check($newPassword, $updatedTenantAdmin->password));

        $auditLog = AuditLog::query()
            ->where('entity', 'user')
            ->where('entity_id', (string) $tenantAdmin->id)
            ->where('action', 'password_reset')
            ->firstOrFail();
        $this->assertArrayNotHasKey('password', $auditLog->after);
        $this->assertArrayNotHasKey('password_hash', $auditLog->after);
    }

    public function test_super_admin_can_reset_password_for_a_membership_only_tenant_admin(): void
    {
        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $tenantAdmin = User::factory()->create([
            'role' => 'customer',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $tenantAdmin->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);
        $newPassword = 'StrongPassword#2026';
        $oldPasswordHash = $tenantAdmin->password;

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.edit', $tenant))
            ->assertOk()
            ->assertSee($tenantAdmin->email);

        $this->actingAs($superAdmin)
            ->put(route('admin.tenants.users.password.update', [$tenant, $tenantAdmin]), [
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('admin.tenants.edit', $tenant))
            ->assertSessionHas('status');

        $this->assertNotSame($oldPasswordHash, $tenantAdmin->fresh()->password);
        $this->assertTrue(Hash::check($newPassword, $tenantAdmin->fresh()->password));
    }

    public function test_password_reset_requires_matching_confirmation(): void
    {
        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $oldPasswordHash = $tenantAdmin->password;

        $this->actingAs($superAdmin)
            ->put(route('admin.tenants.users.password.update', [$tenant, $tenantAdmin]), [
                'password' => 'StrongPassword#2026',
                'password_confirmation' => 'DifferentPassword#2026',
            ])
            ->assertSessionHasErrors([
                'password' => 'Konfirmasi kata sandi baru tidak cocok.',
            ]);

        $this->assertSame($oldPasswordHash, $tenantAdmin->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_tenant_admin_cannot_reset_a_tenant_admin_password(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $oldPasswordHash = $tenantAdmin->password;

        $this->actingAs($tenantAdmin)
            ->put(route('admin.tenants.users.password.update', [$tenant, $tenantAdmin]), [
                'password' => 'StrongPassword#2026',
                'password_confirmation' => 'StrongPassword#2026',
            ])
            ->assertForbidden();

        $this->assertSame($oldPasswordHash, $tenantAdmin->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_super_admin_cannot_reset_another_tenant_admin_password(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $otherTenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $oldPasswordHash = $tenantAdmin->password;

        $this->actingAs($superAdmin)
            ->put(route('admin.tenants.users.password.update', [$tenant, $tenantAdmin]), [
                'password' => 'StrongPassword#2026',
                'password_confirmation' => 'StrongPassword#2026',
            ])
            ->assertNotFound();

        $this->assertSame($oldPasswordHash, $tenantAdmin->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
