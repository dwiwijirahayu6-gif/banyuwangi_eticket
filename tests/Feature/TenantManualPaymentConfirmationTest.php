<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CommissionScheme;
use App\Models\Destination;
use App\Models\PaymentEvent;
use App\Models\Tenant;
use App\Models\TenantPaymentSetting;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantManualPaymentConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_can_confirm_a_static_qris_payment_and_issue_tickets(): void
    {
        [$tenant, $owner, $booking] = $this->createTenantBooking();

        $this->actingAs($owner)->get(route('tenant.reservasi.show', [
            'tenant' => $tenant->code,
            'booking' => $booking->booking_code,
        ]))->assertOk()->assertSee('Konfirmasi Dana Diterima');

        $response = $this->actingAs($owner)->post(
            route('tenant.reservasi.confirm-payment', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]),
        );

        $response->assertRedirect(route('tenant.reservasi.show', [
            'tenant' => $tenant->code,
            'booking' => $booking->booking_code,
        ]))->assertSessionHas('success');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payment_attempts', [
            'payment_id' => $booking->payment->id,
            'provider_name' => 'tenant-static-qris',
            'status' => 'paid',
        ]);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseHas('platform_commissions', [
            'tenant_id' => $tenant->id,
            'gross_amount' => '20000.0000',
            'commission_rate' => '0.0500',
            'commission_amount' => '1000.0000',
            'status' => 'pending',
        ]);

        $manualEvent = PaymentEvent::query()
            ->where('event_type', 'payment.manually_confirmed')
            ->firstOrFail();
        $this->assertSame($owner->id, $manualEvent->payload_json['confirmed_by_user_id']);
        $this->assertSame($tenant->id, $manualEvent->payload_json['tenant_id']);

        $this->actingAs($owner)->post(
            route('tenant.reservasi.confirm-payment', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]),
        )->assertSessionHas('success');

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertDatabaseCount('platform_commissions', 1);
    }

    public function test_user_without_tenant_membership_cannot_confirm_payment(): void
    {
        [$tenant, , $booking] = $this->createTenantBooking();
        $operator = User::factory()->create([
            'role' => 'field_officer',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $response = $this->actingAs($operator)->post(
            route('tenant.reservasi.confirm-payment', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]),
        );

        $response->assertForbidden();
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'pending_payment',
        ]);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_commission_uses_the_rate_effective_when_payment_is_confirmed(): void
    {
        [$tenant, $owner, $booking] = $this->createTenantBooking();
        CommissionScheme::create([
            'tenant_id' => $tenant->id,
            'commission_rate' => 0.125,
            'valid_from' => now()->subDay(),
            'valid_to' => null,
        ]);

        $this->actingAs($owner)->post(
            route('tenant.reservasi.confirm-payment', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]),
        )->assertSessionHas('success');

        $this->assertDatabaseHas('platform_commissions', [
            'tenant_id' => $tenant->id,
            'booking_item_id' => $booking->items()->value('id'),
            'commission_rate' => '0.1250',
            'commission_amount' => '2500.0000',
            'status' => 'pending',
        ]);
    }

    public function test_tenant_cannot_manually_confirm_midtrans_payment(): void
    {
        [$tenant, $owner, $booking] = $this->createTenantBooking('midtrans');

        $response = $this->actingAs($owner)->post(
            route('tenant.reservasi.confirm-payment', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]),
        );

        $response->assertRedirect(route('tenant.reservasi.show', [
            'tenant' => $tenant->code,
            'booking' => $booking->booking_code,
        ]))->assertSessionHas('error');
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'pending_payment',
        ]);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_static_qris_cannot_be_paid_through_the_local_simulation_endpoint(): void
    {
        [, , $booking] = $this->createTenantBooking();
        app(BookingService::class)->grantAccess($booking);

        $this->post(route('payment.simulate', $booking))->assertNotFound();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'pending_payment',
        ]);
        $this->assertDatabaseCount('tickets', 0);
    }

    /**
     * @return array{Tenant, User, Booking}
     */
    private function createTenantBooking(string $providerName = 'tenant-static-qris'): array
    {
        config(['services.payment_gateway' => 'static_qris']);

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

        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Pantai Test',
            'slug' => 'pantai-test-'.$tenant->id,
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);
        $ticketType = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk',
            'category' => 'Reguler',
            'price' => 20000,
        ]);

        if ($providerName === 'tenant-static-qris') {
            TenantPaymentSetting::create([
                'tenant_id' => $tenant->id,
                'merchant_name' => 'Banyuwangi E-Ticket',
                'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
                'mode' => 'static',
                'status' => 'active',
            ]);
        }

        $visitDate = now('Asia/Jakarta')->toDateString();
        DB::table('visit_slots')->insert([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => $visitDate,
            'quota_capacity' => 10,
            'quota_remaining' => 10,
            'is_active' => true,
        ]);

        $booking = app(BookingService::class)->checkout($destination, [
            'visit_date' => $visitDate,
            'customer_name' => 'Pengunjung Test',
            'customer_email' => 'pengunjung@example.com',
            'customer_phone' => '081234567890',
            'quantities' => [$ticketType->id => 1],
        ]);
        if ($providerName !== 'tenant-static-qris') {
            $booking->payment->attempts()->update([
                'provider_name' => $providerName,
            ]);
        }

        return [$tenant, $owner, $booking->fresh('payment')];
    }
}
