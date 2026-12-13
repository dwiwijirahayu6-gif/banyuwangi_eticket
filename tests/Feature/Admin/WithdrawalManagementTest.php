<?php

namespace Tests\Feature\Admin;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WithdrawalManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_commission_management(): void
    {
        $this->get(route('admin.platform-commissions.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_manage_platform_commissions(): void
    {
        $tenant = Tenant::factory()->create();
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($tenantAdmin)
            ->get(route('admin.platform-commissions.index'))
            ->assertForbidden();

        $this->actingAs($tenantAdmin)
            ->post(route('admin.platform-commissions.settle', [
                'tenant' => $tenant,
            ]), [
                'period' => now('Asia/Jakarta')->format('Y-m'),
            ])
            ->assertForbidden();
    }

    public function test_legacy_withdrawal_page_redirects_and_actions_are_unavailable(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.withdrawals.index'))
            ->assertRedirect(route('admin.platform-commissions.index'));

        foreach (['approve', 'reject', 'disburse'] as $action) {
            $this->actingAs($superAdmin)
                ->post(route('admin.withdrawals.'.$action, ['withdrawal' => 999]))
                ->assertNotFound();
        }

        $this->assertDatabaseCount('withdrawals', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
