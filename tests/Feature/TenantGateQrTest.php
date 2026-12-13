<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Gate;
use App\Models\GateQrToken;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantGateQrTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Tenant, 1: User, 2: Destination} */
    private function createTenantWithDestination(string $code, string $destName): array
    {
        $tenant = Tenant::factory()->create(['code' => $code, 'status' => 'active']);
        $user = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role' => 'owner',
        ]);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => $destName,
            'slug' => Str::slug($destName),
            'operating_hours' => '08:00 - 17:00 WIB',
        ]);

        return [$tenant, $user, $destination];
    }

    public function test_tenant_can_manage_gates_issue_print_and_rotate_qr_for_own_destination(): void
    {
        [$tenant, $user, $destination] = $this->createTenantWithDestination('TEN-QR1', 'Pantai Mustika');

        // 1. Halaman daftar gerbang
        $this->actingAs($user)
            ->get(route('tenant.gerbang-tiket', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertSee('Gerbang Tiket')
            ->assertSee('Pantai Mustika');

        // 2. Buat gerbang baru
        $this->actingAs($user)
            ->post(route('tenant.gerbang-tiket.store', ['tenant' => $tenant->code]), [
                'destination_id' => $destination->id,
                'code' => 'GATE-UTAMA',
                'label' => 'Gerbang Utama Pantai',
                'zone' => 'Pintu Timur',
            ])
            ->assertRedirect(route('tenant.gerbang-tiket', ['tenant' => $tenant->code]));

        $gate = Gate::query()->where('destination_id', $destination->id)->where('code', 'GATE-UTAMA')->firstOrFail();

        // 3. Terbitkan QR pertama kali -> tampil kartu QR siap cetak dengan SVG dan identitas lengkap
        $rotateResponse = $this->actingAs($user)
            ->followingRedirects()
            ->post(route('tenant.gerbang-tiket.rotate', ['tenant' => $tenant->code, 'gate' => $gate->id]));

        $rotateResponse->assertOk()
            ->assertSee('Banyuwangi E-Ticket')
            ->assertSee('Pantai Mustika')
            ->assertSee('Gerbang Utama Pantai')
            ->assertSee('Petunjuk Penggunaan QR')
            ->assertSee('Unduh QR (SVG)')
            ->assertSee('Cetak QR')
            ->assertSee('<svg', false);

        // 4. Ekstrak token QR dari halaman cetak & verifikasi ResolveGateScan (/q/{token})
        $qrPage = $this->actingAs($user)
            ->post(route('tenant.gerbang-tiket.rotate', ['tenant' => $tenant->code, 'gate' => $gate->id]));

        $plainToken = $qrPage->getSession()->get('qr_plain');
        $this->assertIsString($plainToken);
        $this->assertGreaterThanOrEqual(22, strlen($plainToken)); // >= 128-bit token

        $this->get(route('customer.scan', ['token' => $plainToken]))
            ->assertRedirect(route('destinations.show', $destination->slug))
            ->assertCookie('customer_session');

        // 5. Regenerasi QR baru mencabut token lama
        $secondRotate = $this->actingAs($user)
            ->post(route('tenant.gerbang-tiket.rotate', ['tenant' => $tenant->code, 'gate' => $gate->id]));
        $newToken = $secondRotate->getSession()->get('qr_plain');

        $this->assertNotSame($plainToken, $newToken);
        $this->assertSame(1, GateQrToken::where('gate_id', $gate->id)->where('status', 'active')->count());
        $this->assertSame(2, GateQrToken::where('gate_id', $gate->id)->where('status', 'revoked')->count());

        // Token lama harus ditolak (404), token baru harus berhasil
        $this->get(route('customer.scan', ['token' => $plainToken]))->assertNotFound();
        $this->get(route('customer.scan', ['token' => $newToken]))
            ->assertRedirect(route('destinations.show', $destination->slug));
    }

    public function test_tenant_cannot_access_or_rotate_another_tenants_gate_qr(): void
    {
        [$tenantA, $userA] = $this->createTenantWithDestination('TEN-QRA', 'Destinasi Alpha');
        [$tenantB, , $destB] = $this->createTenantWithDestination('TEN-QRB', 'Destinasi Beta');

        $gateB = Gate::create([
            'destination_id' => $destB->id,
            'code' => 'GATE-B1',
            'label' => 'Gerbang Beta',
            'status' => 'active',
        ]);

        // Tenant A tidak boleh membuat gerbang untuk destinasi Tenant B
        $this->actingAs($userA)
            ->post(route('tenant.gerbang-tiket.store', ['tenant' => $tenantA->code]), [
                'destination_id' => $destB->id,
                'code' => 'GATE-HACK',
                'label' => 'Gerbang Ilegal',
            ])
            ->assertSessionHasErrors('destination_id');

        // Tenant A tidak boleh melihat atau merotasi QR gerbang milik Tenant B
        $this->actingAs($userA)
            ->get(route('tenant.gerbang-tiket.qr', ['tenant' => $tenantA->code, 'gate' => $gateB->id]))
            ->assertForbidden();

        $this->actingAs($userA)
            ->post(route('tenant.gerbang-tiket.rotate', ['tenant' => $tenantA->code, 'gate' => $gateB->id]))
            ->assertForbidden();

        $this->actingAs($userA)
            ->get(route('tenant.gerbang-tiket', ['tenant' => $tenantB->code]))
            ->assertForbidden();

        $this->assertSame(0, GateQrToken::where('gate_id', $gateB->id)->count());
    }

    public function test_super_admin_has_no_gate_menu_and_cannot_access_or_manage_admin_gates(): void
    {
        [, , $destination] = $this->createTenantWithDestination('TEN-SA', 'Destinasi SA');
        $gate = Gate::create([
            'destination_id' => $destination->id,
            'code' => 'GATE-SA1',
            'label' => 'Gerbang Utama',
            'status' => 'active',
        ]);

        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Navbar Super Admin tidak menampilkan menu Gerbang Tiket
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Gerbang Tiket')
            ->assertDontSee('/admin/gates');

        // GatePolicy menolak akses Super Admin
        $this->assertFalse($superAdmin->can('viewAny', Gate::class));
        $this->assertFalse($superAdmin->can('create', Gate::class));
        $this->assertFalse($superAdmin->can('update', $gate));
        $this->assertFalse($superAdmin->can('rotateQr', $gate));

        // Endpoint lama /admin/gates ditolak dengan 403
        $this->actingAs($superAdmin)->get('/admin/gates')->assertForbidden();
        $this->actingAs($superAdmin)->post('/admin/gates', [
            'destination_id' => $destination->id,
            'code' => 'GATE-X',
            'label' => 'Gerbang X',
        ])->assertForbidden();
        $this->actingAs($superAdmin)->post("/admin/gates/{$gate->id}/rotate")->assertForbidden();
        $this->actingAs($superAdmin)->get("/admin/gates/{$gate->id}/qr")->assertForbidden();
    }
}
