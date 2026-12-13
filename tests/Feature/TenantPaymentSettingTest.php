<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TenantPaymentSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_save_tenant_qris_and_it_is_active_immediately(): void
    {
        [$tenant, $owner] = $this->createTenantOwner();

        $response = $this->actingAs($owner)->put(
            route('tenant.payment-setting.update', ['tenant' => $tenant->code]),
            [
                'merchant_name' => 'BANYUWUWANGI E-TICKET',
                'nmid' => 'ID1026661980718',
                'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
            ],
        );

        $response->assertRedirect(route('tenant.payment-setting.edit', ['tenant' => $tenant->code]));
        $this->assertDatabaseHas('tenant_payment_settings', [
            'tenant_id' => $tenant->id,
            'nmid' => 'ID1026661980718',
            'status' => 'active',
        ]);
    }

    public function test_owner_cannot_submit_qris_to_another_tenant(): void
    {
        [$tenantA, $owner] = $this->createTenantOwner();
        $tenantB = Tenant::factory()->create(['status' => 'active']);

        $response = $this->actingAs($owner)->put(
            route('tenant.payment-setting.update', ['tenant' => $tenantB->code]),
            [
                'merchant_name' => 'QRIS Tenant Lain',
                'nmid' => 'ID9999999999999',
                'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
            ],
        );

        $response->assertForbidden();
        $this->assertDatabaseMissing('tenant_payment_settings', [
            'tenant_id' => $tenantB->id,
        ]);
    }

    public function test_upload_must_contain_a_readable_qris(): void
    {
        [$tenant, $owner] = $this->createTenantOwner();

        $response = $this->actingAs($owner)->put(
            route('tenant.payment-setting.update', ['tenant' => $tenant->code]),
            [
                'merchant_name' => 'BANYUWUWANGI E-TICKET',
                'nmid' => 'ID1026661980718',
                'qris_image' => UploadedFile::fake()->image('qris.png', 300, 300),
            ],
        );

        $response->assertSessionHasErrors('qris_image');
        $this->assertDatabaseMissing('tenant_payment_settings', [
            'tenant_id' => $tenant->id,
        ]);
    }

    private function createTenantOwner(): array
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $owner = User::factory()->create([
            'role' => 'tenant_admin',
            'status' => 'active',
            'tenant_id' => $tenant->id,
            'email_verified_at' => now(),
        ]);

        UserTenantRole::create([
            'user_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        return [$tenant, $owner];
    }
}
