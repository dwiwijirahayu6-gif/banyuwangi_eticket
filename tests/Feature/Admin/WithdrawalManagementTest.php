<?php

namespace Tests\Feature\Admin;

use App\Models\LedgerEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WithdrawalManagementTest extends TestCase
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

    /**
     * @return array{Tenant, Withdrawal}
     */
    private function createWithdrawal(float $amount = 75000, string $status = 'pending'): array
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Pengelola Bangsring',
            'code' => 'TEN-BANGSRING',
        ]);

        $withdrawal = Withdrawal::create([
            'tenant_id' => $tenant->id,
            'amount' => $amount,
            'status' => $status,
            'bank_account_info' => 'BCA - ****7890 a.n. Pengelola Bangsring',
        ]);

        return [$tenant, $withdrawal];
    }

    private function addLedgerBalance(Tenant $tenant, float $amount): void
    {
        LedgerEntry::create([
            'tenant_id' => $tenant->id,
            'transaction_type' => 'credit_sale',
            'amount' => $amount,
            'balance_after' => $amount,
        ]);
    }

    public function test_guest_is_redirected_from_withdrawal_management(): void
    {
        $this->get(route('admin.withdrawals.index'))
            ->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_manage_withdrawals(): void
    {
        [$tenant, $withdrawal] = $this->createWithdrawal();
        $tenantAdmin = User::factory()->create([
            'role' => 'tenant_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($tenantAdmin)
            ->get(route('admin.withdrawals.index'))
            ->assertForbidden();

        $this->actingAs($tenantAdmin)
            ->post(route('admin.withdrawals.approve', $withdrawal))
            ->assertForbidden();
    }

    public function test_super_admin_can_review_and_disburse_a_withdrawal(): void
    {
        [$tenant, $withdrawal] = $this->createWithdrawal(150000);
        $this->addLedgerBalance($tenant, 200000);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->get(route('admin.withdrawals.index'))
            ->assertOk()
            ->assertSee('Pengelola Bangsring')
            ->assertSee('BCA - ****7890 a.n. Pengelola Bangsring');

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.approve', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('status');

        $withdrawal->refresh();
        $this->assertSame('approved', $withdrawal->status);
        $this->assertSame($superAdmin->id, $withdrawal->approved_by_user_id);

        $balanceInfo = app(LedgerService::class)->getBalanceInfo($tenant->id);
        $this->assertSame(150000.0, $balanceInfo['pending_withdrawals']);
        $this->assertSame(50000.0, $balanceInfo['available_balance']);

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.disburse', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('status');

        $withdrawal->refresh();
        $this->assertSame('disbursed', $withdrawal->status);
        $this->assertDatabaseHas('ledger_entries', [
            'tenant_id' => $tenant->id,
            'withdrawal_id' => $withdrawal->id,
            'transaction_type' => 'debit_withdrawal',
            'amount' => '150000.0000',
            'balance_after' => '50000.0000',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'withdrawal',
            'entity_id' => (string) $withdrawal->id,
            'action' => 'disburse',
            'actor_id' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.disburse', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('error');

        $this->assertSame(1, LedgerEntry::where('withdrawal_id', $withdrawal->id)->count());
    }

    public function test_rejecting_withdrawal_releases_its_reserved_balance(): void
    {
        [$tenant, $withdrawal] = $this->createWithdrawal(75000);
        $this->addLedgerBalance($tenant, 100000);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.reject', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('status');

        $this->assertSame('rejected', $withdrawal->fresh()->status);
        $this->assertSame(100000.0, app(LedgerService::class)->getBalanceInfo($tenant->id)['available_balance']);
        $this->assertDatabaseMissing('ledger_entries', [
            'withdrawal_id' => $withdrawal->id,
            'transaction_type' => 'debit_withdrawal',
        ]);
    }

    public function test_pending_withdrawal_cannot_be_disbursed_directly(): void
    {
        [$tenant, $withdrawal] = $this->createWithdrawal(75000);
        $this->addLedgerBalance($tenant, 100000);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.disburse', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('error');

        $this->assertSame('pending', $withdrawal->fresh()->status);
        $this->assertDatabaseMissing('ledger_entries', [
            'withdrawal_id' => $withdrawal->id,
            'transaction_type' => 'debit_withdrawal',
        ]);
    }

    public function test_disbursement_is_rejected_when_ledger_balance_is_insufficient(): void
    {
        [$tenant, $withdrawal] = $this->createWithdrawal(150000, 'approved');
        $this->addLedgerBalance($tenant, 100000);
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->from(route('admin.withdrawals.index'))
            ->post(route('admin.withdrawals.disburse', $withdrawal))
            ->assertRedirect(route('admin.withdrawals.index'))
            ->assertSessionHas('error', 'Saldo ledger tidak mencukupi untuk mencatat pencairan ini.');

        $this->assertSame('approved', $withdrawal->fresh()->status);
        $this->assertDatabaseMissing('ledger_entries', [
            'withdrawal_id' => $withdrawal->id,
            'transaction_type' => 'debit_withdrawal',
        ]);
    }
}
