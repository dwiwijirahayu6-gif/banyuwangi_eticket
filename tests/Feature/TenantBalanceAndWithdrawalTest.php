<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantBalanceAndWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_balance_page_redirects_to_monthly_platform_commission_statement(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'active',
        ]);
        $owner = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        $this->actingAs($owner)
            ->get(route('tenant.saldo-penarikan', ['tenant' => $tenant->code]))
            ->assertRedirect(route('tenant.platform-commissions.index', ['tenant' => $tenant->code]));
    }

    public function test_tenant_cannot_submit_a_legacy_withdrawal_request(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'active',
        ]);
        $owner = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $owner->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        $this->actingAs($owner)
            ->post(route('tenant.saldo-penarikan.store', ['tenant' => $tenant->code]), [
                'amount' => 100000,
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('withdrawals', 0);
    }
}
