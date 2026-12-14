<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminTenantRestrictionTest extends TestCase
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

    public function test_super_admin_can_view_tenant_index_and_readonly_detail_without_edit_form(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create(['name' => 'Pengelola Red Island', 'status' => 'active']);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Pantai Pulau Merah',
            'slug' => 'pulau-merah',
            'location' => 'Pesanggaran, Banyuwangi',
            'description' => 'Pantai dengan pulau kecil berwarna merah.',
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);
        TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk Lokal',
            'category' => 'Tiket Wisatawan Lokal',
            'price' => 15000,
            'stock_qty' => 100,
            'is_available' => true,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.index'))
            ->assertOk()
            ->assertSee('Lihat Detail')
            ->assertDontSee('Detail &amp; Edit', false);

        $this->actingAs($superAdmin)
            ->get(route('admin.tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Profil Destinasi &amp; Operasional (Read-Only)', false)
            ->assertSee('Pantai Pulau Merah')
            ->assertSee('Tiket Masuk Lokal')
            ->assertDontSee('Simpan Perubahan Destinasi');
    }

    public function test_super_admin_cannot_update_tenant_profile_via_put_or_patch_requests(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create(['name' => 'Pengelola Asli', 'status' => 'active']);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Destinasi Asli',
            'slug' => 'destinasi-asli',
            'location' => 'Banyuwangi',
            'description' => 'Deskripsi asli',
            'operating_hours' => '08:00 - 16:00 WIB',
        ]);

        $this->assertFalse($superAdmin->can('update', $tenant));

        $payload = [
            'destination_name' => 'Diubah Super Admin',
            'location' => 'Lokasi Baru',
            'description' => 'Deskripsi baru',
        ];

        $this->actingAs($superAdmin)
            ->put(route('admin.tenants.update', $tenant), $payload)
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->patch(route('admin.tenants.update', $tenant), $payload)
            ->assertForbidden();

        $this->assertSame('Pengelola Asli', $tenant->fresh()->name);
        $this->assertSame('Destinasi Asli', $destination->fresh()->name);
    }

    public function test_super_admin_retains_monitoring_commission_status_and_withdrawal_permissions(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = Tenant::factory()->create(['status' => 'inactive']);

        $this->actingAs($superAdmin)
            ->post(route('admin.tenants.status', $tenant), ['status' => 'active'])
            ->assertRedirect();
        $this->assertSame('active', $tenant->fresh()->status);

        $this->actingAs($superAdmin)
            ->post(route('admin.tenants.commission.store', $tenant), [
                'commission_rate' => 7.5,
                'effective_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('admin.tenants.show', $tenant));

        $this->actingAs($superAdmin)
            ->get(route('admin.withdrawals.index'))
            ->assertRedirect(route('admin.platform-commissions.index'));

        $this->actingAs($superAdmin)
            ->get(route('admin.platform-commissions.index'))
            ->assertOk();
    }
}
