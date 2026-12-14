<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Destination;
use App\Models\PlatformCommission;
use App\Models\PlatformCommissionCredit;
use App\Models\PlatformPaymentSetting;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VisitSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformCommissionBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_settle_one_tenant_month_without_changing_other_periods(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $tenantA = Tenant::factory()->create(['name' => 'Tenant Bangsring', 'code' => 'TEN-BANGSRING']);
        $tenantB = Tenant::factory()->create(['name' => 'Tenant Pulau Merah', 'code' => 'TEN-PULAUMERAH']);
        $this->createCommission($tenantA, '2026-12-04 10:00:00', 100000, 5000);
        $this->createCommission($tenantA, '2026-12-08 10:00:00', 50000, 2500);
        [$previousMonth] = $this->createCommission($tenantA, '2026-11-18 10:00:00', 20000, 1000);
        [$otherTenant] = $this->createCommission($tenantB, '2026-12-09 10:00:00', 10000, 500);
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.platform-commissions.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertSee('Tenant Bangsring')
            ->assertSee('Rp 8.000')
            ->assertViewHas('grossRevenue', 160000.0)
            ->assertViewHas('commissionDue', 8000.0);

        $this->actingAs($superAdmin)
            ->post(route('admin.platform-commissions.settle', [
                'tenant' => $tenantA,
                'period' => '2026-12',
            ]), [
                'period' => '2026-12',
            ])
            ->assertRedirect(route('admin.platform-commissions.index', ['period' => '2026-12']))
            ->assertSessionHas('status');

        $this->assertSame(2, PlatformCommission::query()
            ->where('tenant_id', $tenantA->id)
            ->whereDate('period_month', '2026-12-01')
            ->where('status', 'paid')
            ->count());
        $this->assertDatabaseHas('platform_commissions', [
            'id' => $previousMonth->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('platform_commissions', [
            'id' => $otherTenant->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('platform_commissions', [
            'tenant_id' => $tenantA->id,
            'settled_by_user_id' => $superAdmin->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'platform_commission',
            'entity_id' => (string) $tenantA->id,
            'action' => 'settle_period',
            'actor_id' => $superAdmin->id,
        ]);
    }

    public function test_super_admin_can_close_a_period_fully_covered_by_refund_credit(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $tenant = Tenant::factory()->create(['name' => 'Tenant Kredit', 'code' => 'TEN-KREDIT']);
        [$refundedCommission] = $this->createCommission($tenant, '2026-11-18 10:00:00', 100000, 5000);
        [$currentCommission] = $this->createCommission($tenant, '2026-12-08 10:00:00', 100000, 5000);
        $refundedCommission->update([
            'status' => 'paid',
            'voided_at' => now(),
        ]);
        $credit = PlatformCommissionCredit::query()->create([
            'tenant_id' => $tenant->id,
            'platform_commission_id' => $refundedCommission->id,
            'available_from_period' => '2026-12-01',
            'credit_amount' => 5000,
            'remaining_amount' => 5000,
        ]);
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.platform-commissions.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertSee('Rp 5.000')
            ->assertSee('Catat pelunasan kredit');

        $this->actingAs($superAdmin)
            ->post(route('admin.platform-commissions.settle', [
                'tenant' => $tenant,
                'period' => '2026-12',
            ]), [
                'period' => '2026-12',
            ])
            ->assertRedirect(route('admin.platform-commissions.index', ['period' => '2026-12']))
            ->assertSessionHas('status', 'Tagihan periode ini ditutup menggunakan kredit refund yang tersedia.');

        $this->assertDatabaseHas('platform_commissions', [
            'id' => $currentCommission->id,
            'status' => 'paid',
            'credit_applied_amount' => 5000,
        ]);
        $this->assertDatabaseHas('platform_commission_credits', [
            'id' => $credit->id,
            'remaining_amount' => 0,
        ]);
    }

    public function test_tenant_can_only_view_its_own_monthly_commission_summary(): void
    {
        $tenantA = Tenant::factory()->create(['name' => 'Tenant A', 'code' => 'TEN-A']);
        $tenantB = Tenant::factory()->create(['name' => 'Tenant B', 'code' => 'TEN-B']);
        $tenantOwner = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenantA->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $tenantOwner->id,
            'tenant_id' => $tenantA->id,
            'role' => 'tenant_admin',
        ]);
        $this->createCommission($tenantA, '2026-12-04 10:00:00', 100000, 5000);
        $this->createCommission($tenantB, '2026-12-08 10:00:00', 200000, 10000);

        $this->actingAs($tenantOwner)
            ->get(route('tenant.platform-commissions.index', [
                'tenant' => $tenantA->code,
                'period' => '2026-12',
            ]))
            ->assertOk()
            ->assertSee('Tenant A')
            ->assertSee('Rp 5.000')
            ->assertDontSee('Tenant B');

        $this->actingAs($tenantOwner)
            ->get(route('tenant.platform-commissions.index', [
                'tenant' => $tenantB->code,
                'period' => '2026-12',
            ]))
            ->assertForbidden();
    }

    public function test_invalid_period_is_rejected_before_billing_or_settlement(): void
    {
        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.platform-commissions.index', ['period' => '2026-13']))
            ->assertSessionHasErrors('period');

        $this->actingAs($superAdmin)
            ->post(route('admin.platform-commissions.settle', ['tenant' => $tenant]), [
                'period' => 'not-a-month',
            ])
            ->assertSessionHasErrors('period');

        $this->assertDatabaseCount('platform_commissions', 0);
    }

    public function test_super_admin_can_upload_platform_qris_for_commission_payments(): void
    {
        Storage::fake('public');
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($superAdmin)->post(
            route('admin.platform-commissions.qris.store'),
            [
                'period' => '2026-12',
                'qris_image' => UploadedFile::fake()->image('platform-qris.png'),
            ],
        );

        $response->assertRedirect(route('admin.platform-commissions.index', ['period' => '2026-12']))
            ->assertSessionHas('status');

        $setting = PlatformPaymentSetting::query()
            ->where('setting_key', PlatformPaymentSetting::COMMISSION_QRIS_KEY)
            ->firstOrFail();

        Storage::disk('public')->assertExists($setting->qris_image_path);
        $this->assertSame($superAdmin->id, $setting->updated_by_user_id);
    }

    public function test_tenant_admin_cannot_upload_platform_qris(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $tenantAdmin = $this->createTenantOwner($tenant);

        $this->actingAs($tenantAdmin)
            ->post(route('admin.platform-commissions.qris.store'), [
                'qris_image' => UploadedFile::fake()->image('tenant-qris.png'),
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('platform_payment_settings', 0);
        Storage::disk('public')->assertDirectoryEmpty('platform/commission-qris');
    }

    public function test_invalid_platform_qris_upload_is_rejected(): void
    {
        Storage::fake('public');
        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.platform-commissions.qris.store'), [
                'qris_image' => UploadedFile::fake()->create('qris.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors('qris_image');

        $this->assertDatabaseCount('platform_payment_settings', 0);
        Storage::disk('public')->assertDirectoryEmpty('platform/commission-qris');
    }

    public function test_tenant_sees_platform_qris_and_exact_due_amount_for_unpaid_commission(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create(['name' => 'Tenant Banyuwangi', 'code' => 'TEN-BWI', 'status' => 'active']);
        $tenantAdmin = $this->createTenantOwner($tenant);
        $this->createCommission($tenant, '2026-12-04 10:00:00', 100000, 5000);
        $imagePath = 'platform/commission-qris/platform.png';
        Storage::disk('public')->put($imagePath, 'test image');
        PlatformPaymentSetting::factory()->create([
            'qris_image_path' => $imagePath,
        ]);

        $this->actingAs($tenantAdmin)
            ->get(route('tenant.platform-commissions.index', [
                'tenant' => $tenant->code,
                'period' => '2026-12',
            ]))
            ->assertOk()
            ->assertSee('Rp 5.000')
            ->assertSee(Storage::disk('public')->url($imagePath))
            ->assertSee('QRIS statis');
    }

    /**
     * @return array{PlatformCommission, BookingItem}
     */
    private function createCommission(Tenant $tenant, string $paidAt, float $gross, float $commission): array
    {
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Destinasi '.$tenant->code,
            'slug' => 'destinasi-'.$tenant->code.'-'.str_replace([' ', ':'], '-', $paidAt),
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);
        $ticketType = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket '.$tenant->code,
            'price' => $gross,
        ]);
        $visitDate = substr($paidAt, 0, 10);
        $slot = VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => $visitDate,
            'quota_capacity' => 100,
            'quota_remaining' => 100,
        ]);
        $booking = Booking::create([
            'booking_code' => 'BOOK-'.$tenant->id.'-'.str_replace([' ', ':', '-'], '', $paidAt),
            'customer_name' => 'Pelanggan '.$tenant->code,
            'customer_email' => 'pelanggan-'.$tenant->id.'@example.test',
            'customer_phone' => '081234567890',
            'total_amount' => $gross,
            'status' => 'paid',
            'visit_date' => $visitDate,
            'paid_at' => $paidAt,
        ]);
        $bookingItem = BookingItem::create([
            'booking_id' => $booking->id,
            'tenant_id' => $tenant->id,
            'ticket_type_id' => $ticketType->id,
            'visit_slot_id' => $slot->id,
            'quantity' => 1,
            'unit_price_snapshot' => $gross,
            'subtotal' => $gross,
        ]);
        $platformCommission = PlatformCommission::create([
            'tenant_id' => $tenant->id,
            'booking_item_id' => $bookingItem->id,
            'period_month' => substr($paidAt, 0, 7).'-01',
            'gross_amount' => $gross,
            'commission_rate' => $gross > 0 ? $commission / $gross : 0,
            'commission_amount' => $commission,
            'status' => 'pending',
        ]);

        return [$platformCommission, $bookingItem];
    }

    private function createTenantOwner(Tenant $tenant): User
    {
        $tenantOwner = User::factory()->create([
            'role' => 'tenant_admin',
            'status' => 'active',
            'tenant_id' => $tenant->id,
            'email_verified_at' => now(),
        ]);

        UserTenantRole::create([
            'user_id' => $tenantOwner->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        return $tenantOwner;
    }
}
