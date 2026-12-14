<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Destination;
use App\Models\RefundRequest;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VisitSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_cancel_a_paid_booking_without_refund_details(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $booking = Booking::factory()->create([
            'status' => 'paid',
            'total_amount' => 10000,
            'visit_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'paid_at' => now(),
        ]);
        $this->createBookingItem($booking, $tenant);
        $route = route('bookings.cancel', ['booking' => $booking->booking_code]);
        $session = ['booking_access' => [$booking->booking_code]];

        $this->withSession($session)
            ->post($route, [])
            ->assertRedirect(route('bookings.show', ['booking' => $booking->booking_code]))
            ->assertSessionHasErrors([
                'refund_method',
                'refund_provider',
                'refund_account_holder',
                'refund_account_identifier',
            ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseCount('refund_requests', 0);

        $this->withSession($session)
            ->post($route, [
                'refund_method' => 'e_wallet',
                'refund_provider' => 'DANA',
                'refund_account_holder' => 'Refund Customer',
                'refund_account_identifier' => '081234567890',
            ])
            ->assertRedirect(route('bookings.show', ['booking' => $booking->booking_code]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
        $refundRequest = RefundRequest::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame($tenant->id, $refundRequest->tenant_id);
        $this->assertSame('e_wallet', $refundRequest->method);
        $this->assertSame('DANA', $refundRequest->provider);
        $this->assertSame('Refund Customer', $refundRequest->account_holder);
        $this->assertSame('081234567890', $refundRequest->account_identifier);
    }

    public function test_tenant_can_process_its_refund_and_the_account_details_are_masked_afterward(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $tenantAdmin = $this->createTenantAdmin($tenant);
        $booking = $this->createCancelledBooking();
        $this->createBookingItem($booking, $tenant);
        $refundRequest = RefundRequest::factory()->create([
            'booking_id' => $booking->id,
            'tenant_id' => $tenant->id,
            'account_holder' => 'Refund Customer',
            'account_identifier' => '081234567890',
        ]);
        $route = route('tenant.reservasi.refund.process', [
            'tenant' => $tenant->code,
            'booking' => $booking->booking_code,
        ]);

        $this->actingAs($tenantAdmin)
            ->get(route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]))
            ->assertOk()
            ->assertSee('Refund Customer')
            ->assertSee('081234567890');

        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($superAdmin)
            ->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertDontSee('Refund Customer');
        $this->actingAs($superAdmin)
            ->post(route('admin.refunds.process', ['refundRequest' => $refundRequest]), [
                'transfer_reference' => 'ADMIN-UNAUTHORIZED',
            ])
            ->assertNotFound();

        $this->actingAs($tenantAdmin)
            ->post($route, [])
            ->assertSessionHasErrors('transfer_reference');

        $this->actingAs($tenantAdmin)
            ->post($route, ['transfer_reference' => 'TRX-REFUND-123'])
            ->assertRedirect(route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('refund_requests', [
            'id' => $refundRequest->id,
            'status' => 'processed',
            'processed_by_user_id' => $tenantAdmin->id,
            'transfer_reference' => 'TRX-REFUND-123',
        ]);

        $this->actingAs($tenantAdmin)
            ->post($route, ['transfer_reference' => 'TRX-REFUND-DUPLICATE'])
            ->assertRedirect(route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]))
            ->assertSessionHas('error', 'Permintaan refund ini sudah diproses.');

        $this->actingAs($tenantAdmin)
            ->get(route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ]))
            ->assertOk()
            ->assertDontSee('081234567890')
            ->assertSee('****7890');
    }

    public function test_tenant_refund_menu_lists_only_requests_for_its_tenant(): void
    {
        $tenantA = Tenant::factory()->create(['status' => 'active']);
        $tenantB = Tenant::factory()->create(['status' => 'active']);
        $tenantAdmin = $this->createTenantAdmin($tenantA);
        $bookingA = $this->createCancelledBooking();
        $bookingB = $this->createCancelledBooking();
        $this->createBookingItem($bookingA, $tenantA);
        $this->createBookingItem($bookingB, $tenantB);

        RefundRequest::factory()->create([
            'booking_id' => $bookingA->id,
            'tenant_id' => $tenantA->id,
        ]);
        RefundRequest::factory()->create([
            'booking_id' => $bookingB->id,
            'tenant_id' => $tenantB->id,
        ]);

        $fieldOfficer = User::factory()->create([
            'role' => 'field_officer',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $fieldOfficer->id,
            'tenant_id' => $tenantA->id,
            'role' => 'field_officer',
        ]);

        $this->actingAs($fieldOfficer)
            ->get(route('tenant.reservasi.refunds', ['tenant' => $tenantA->code]))
            ->assertForbidden();

        $this->actingAs($tenantAdmin)
            ->get(route('tenant.reservasi.refunds', ['tenant' => $tenantA->code]))
            ->assertOk()
            ->assertSee('Pengembalian Dana')
            ->assertSee($bookingA->booking_code)
            ->assertDontSee($bookingB->booking_code)
            ->assertSee('Lihat &amp; Validasi Refund', false);
    }

    public function test_cross_tenant_refund_is_hidden_from_tenant_and_processed_by_super_admin(): void
    {
        $tenantA = Tenant::factory()->create(['status' => 'active']);
        $tenantB = Tenant::factory()->create(['status' => 'active']);
        $tenantAdmin = $this->createTenantAdmin($tenantA);
        $booking = $this->createCancelledBooking();
        $this->createBookingItem($booking, $tenantA);
        $this->createBookingItem($booking, $tenantB);
        $refundRequest = RefundRequest::factory()->create([
            'booking_id' => $booking->id,
            'tenant_id' => null,
            'account_holder' => 'Cross Tenant Customer',
            'account_identifier' => 'cross-tenant-account-9441',
        ]);

        $this->actingAs($tenantAdmin)
            ->get(route('tenant.reservasi.show', [
                'tenant' => $tenantA->code,
                'booking' => $booking->booking_code,
            ]))
            ->assertOk()
            ->assertDontSee('Cross Tenant Customer')
            ->assertDontSee('cross-tenant-account-9441');

        $this->actingAs($tenantAdmin)
            ->post(route('tenant.reservasi.refund.process', [
                'tenant' => $tenantA->code,
                'booking' => $booking->booking_code,
            ]), ['transfer_reference' => 'TENANT-UNAUTHORIZED'])
            ->assertNotFound();

        $this->actingAs($tenantAdmin)
            ->get(route('admin.refunds.index'))
            ->assertForbidden();

        $superAdmin = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertSee('Cross Tenant Customer')
            ->assertSee('cross-tenant-account-9441');

        $this->actingAs($superAdmin)
            ->post(route('admin.refunds.process', ['refundRequest' => $refundRequest]), [
                'transfer_reference' => 'ADMIN-REFUND-456',
            ])
            ->assertRedirect(route('admin.refunds.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('refund_requests', [
            'id' => $refundRequest->id,
            'status' => 'processed',
            'processed_by_user_id' => $superAdmin->id,
            'transfer_reference' => 'ADMIN-REFUND-456',
        ]);
    }

    private function createTenantAdmin(Tenant $tenant): User
    {
        $user = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        UserTenantRole::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        return $user;
    }

    private function createCancelledBooking(): Booking
    {
        return Booking::factory()->create([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
    }

    private function createBookingItem(Booking $booking, Tenant $tenant): void
    {
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Destinasi '.$tenant->code,
            'slug' => 'destinasi-'.$tenant->code.'-'.uniqid(),
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);
        $ticketType = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket '.$tenant->code,
            'price' => 10000,
        ]);
        $slot = VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => $booking->visit_date,
            'quota_capacity' => 100,
            'quota_remaining' => 100,
        ]);

        BookingItem::create([
            'booking_id' => $booking->id,
            'tenant_id' => $tenant->id,
            'ticket_type_id' => $ticketType->id,
            'visit_slot_id' => $slot->id,
            'quantity' => 1,
            'unit_price_snapshot' => 10000,
            'subtotal' => 10000,
        ]);
    }
}
