<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CustomerSession;
use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VisitSlot;
use App\Modules\Ordering\Data\CartLine;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Services\BookingService;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DestinationOperationalStatusTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Tenant, 1: User, 2: Destination, 3: TicketType} */
    private function createDestinationSetup(string $code, string $name): array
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
            'name' => $name,
            'slug' => str($name)->slug()->value(),
            'operating_hours' => '08:00 - 17:00 WIB',
            'operational_status' => Destination::OPERATIONAL_OPEN,
        ]);
        $ticket = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk '.$name,
            'category' => 'Tiket Masuk',
            'price' => 25000,
            'stock_qty' => 100,
            'is_available' => true,
        ]);
        VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => now('Asia/Jakarta')->toDateString(),
            'quota_capacity' => 100,
            'quota_remaining' => 100,
            'is_active' => true,
        ]);

        return [$tenant, $user, $destination, $ticket];
    }

    public function test_tenant_can_close_and_reopen_destination_without_affecting_tenant_admin_status_or_other_destinations(): void
    {
        [$tenantA, $userA, $destA] = $this->createDestinationSetup('TEN-OP1', 'Air Terjun Jagir');
        [$tenantB, , $destB] = $this->createDestinationSetup('TEN-OP2', 'Pantai Boom');

        // Tutup sementara destinasi A
        $this->actingAs($userA)
            ->post(route('tenant.destinasi.operational-status', ['tenant' => $tenantA->code]), [
                'destination_id' => $destA->id,
                'operational_status' => 'closed',
            ])
            ->assertRedirect();

        $this->assertSame('closed', $destA->fresh()->operational_status);
        $this->assertSame('active', $tenantA->fresh()->status);
        $this->assertSame('open', $destB->fresh()->operational_status);

        // Dashboard tenant menampilkan status TUTUP SEMENTARA
        $this->actingAs($userA)
            ->get(route('tenant.dashboard', ['tenant' => $tenantA->code]))
            ->assertOk()
            ->assertSee('STATUS OPERASIONAL: TUTUP SEMENTARA');

        // Katalog dan halaman detail customer menampilkan informasi tutup sementara
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('TUTUP SEMENTARA');

        $this->get(route('tickets.info'))
            ->assertOk()
            ->assertSee('Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.');

        $this->get(route('destinations.show', $destA))
            ->assertOk()
            ->assertSee('Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.');

        // Buka kembali destinasi A
        $this->actingAs($userA)
            ->post(route('tenant.destinasi.operational-status', ['tenant' => $tenantA->code]), [
                'destination_id' => $destA->id,
                'operational_status' => 'open',
            ])
            ->assertRedirect();

        $this->assertSame('open', $destA->fresh()->operational_status);

        $this->actingAs($userA)
            ->get(route('tenant.dashboard', ['tenant' => $tenantA->code]))
            ->assertOk()
            ->assertSee('STATUS OPERASIONAL: BUKA');
    }

    public function test_backend_rejects_checkout_when_destination_is_temporarily_closed_and_preserves_paid_bookings(): void
    {
        [$tenant, $user, $destination, $ticket] = $this->createDestinationSetup('TEN-CHK', 'Kawah Ijen');
        $visitDate = VisitSlot::query()
            ->where('destination_id', $destination->id)
            ->firstOrFail()
            ->visit_date
            ->toDateString();
        $this->assertTrue(VisitSlot::query()
            ->where('destination_id', $destination->id)
            ->whereDate('visit_date', $visitDate)
            ->where('is_active', true)
            ->exists());

        // Buat pesanan lunas terlebih dahulu sebelum destinasi ditutup
        $booking = app(BookingService::class)->checkout($destination, [
            'visit_date' => $visitDate,
            'customer_name' => 'Wisatawan Awal',
            'customer_email' => 'awal@example.test',
            'customer_phone' => '081234567890',
            'quantities' => [$ticket->id => 1],
        ]);
        $paidBooking = app(BookingService::class)->markAsPaid($booking);

        // Tenant menutup sementara destinasi
        $this->actingAs($user)
            ->post(route('tenant.destinasi.operational-status', ['tenant' => $tenant->code]), [
                'destination_id' => $destination->id,
                'operational_status' => 'closed',
            ]);

        // Transaksi yang sudah lunas tidak boleh dibatalkan
        $this->assertSame('paid', $paidBooking->fresh()->status);

        // Permintaan POST checkout langsung harus ditolak oleh backend
        $this->from(route('destinations.show', $destination))
            ->post(route('checkout.store', $destination), [
                'visit_date' => $visitDate,
                'customer_name' => 'Wisatawan Baru',
                'customer_email' => 'baru@example.test',
                'customer_phone' => '081234567890',
                'quantities' => [$ticket->id => 1],
            ])
            ->assertRedirect(route('destinations.show', $destination))
            ->assertSessionHas('error', 'Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.');

        // Kuota tetap 99 (tidak berkurang oleh checkout yang ditolak)
        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $destination->id,
            'quota_remaining' => 99,
        ]);
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_ordering_checkout_service_rejects_closed_destination_even_if_cart_passed_initial_check(): void
    {
        [$tenant, , $destination, $ticket] = $this->createDestinationSetup('TEN-ORD', 'Teluk Hijau');
        $destination->forceFill(['operational_status' => 'closed'])->save();

        $token = OpaqueToken::issue(32);
        $session = new CustomerSession();
        $session->forceFill([
            'destination_id' => $destination->id,
            'session_token_hash' => $token['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        $cartView = new CartView(
            lines: [
                new CartLine(
                    lineKey: 'line-1',
                    ticketTypeId: $ticket->id,
                    tenantId: $tenant->id,
                    visitSlotId: 1,
                    destinationName: $destination->name,
                    ticketTypeName: $ticket->name,
                    visitDate: now()->toDateString(),
                    quantity: 1,
                    unitPrice: 25000,
                    priceAtAdd: 25000,
                    addons: [],
                    addonTotal: 0,
                    lineTotal: 25000,
                    available: true,
                    issues: [],
                ),
            ],
            subtotal: 25000,
            totalTickets: 1,
            hasBlockingIssues: false,
        );

        $mockCart = Mockery::mock(CartService::class);
        $mockCart->shouldReceive('view')->once()->with($session)->andReturn($cartView);

        $service = new CheckoutService($mockCart);

        $this->expectException(CheckoutException::class);
        $this->expectExceptionMessage('Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.');

        $service->checkout($session, 'IDEMPOTENCY-KEY-1');
    }

    public function test_ordering_checkout_uses_cart_grand_total_and_clears_the_cart(): void
    {
        [$tenant, , $destination, $ticket] = $this->createDestinationSetup('TEN-CART', 'Pantai Plengkung');
        $visitSlotId = VisitSlot::query()
            ->where('destination_id', $destination->id)
            ->value('id');
        $token = OpaqueToken::issue(32);
        $session = new CustomerSession();
        $session->forceFill([
            'destination_id' => $destination->id,
            'session_token_hash' => $token['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();
        $cartView = new CartView(
            lines: [
                new CartLine(
                    lineKey: 'line-1',
                    ticketTypeId: $ticket->id,
                    tenantId: $tenant->id,
                    visitSlotId: (int) $visitSlotId,
                    destinationName: $destination->name,
                    ticketTypeName: $ticket->name,
                    visitDate: now('Asia/Jakarta')->toDateString(),
                    quantity: 1,
                    unitPrice: 25000,
                    priceAtAdd: 25000,
                    addons: [],
                    addonTotal: 0,
                    lineTotal: 25000,
                    available: true,
                    issues: [],
                ),
            ],
            subtotal: 25000,
            totalTickets: 1,
            hasBlockingIssues: false,
            serviceFeeAmount: 1000,
        );
        $cart = Mockery::mock(CartService::class);
        $cart->shouldReceive('view')->once()->with($session)->andReturn($cartView);
        $cart->shouldReceive('clear')->once()->with($session);

        $result = (new CheckoutService($cart))->checkout(
            $session,
            'IDEMPOTENCY-KEY-2',
            customerDetails: [
                'name' => 'Pelanggan Uji',
                'email' => 'pelanggan@example.test',
                'phone' => '081234567890',
            ],
        );

        $this->assertSame(26000, (int) $result->booking->total_amount);
        $this->assertDatabaseHas('booking_items', [
            'booking_id' => $result->booking->id,
            'visit_slot_id' => $visitSlotId,
            'subtotal' => 25000,
        ]);
    }

    public function test_tenant_cannot_toggle_another_tenants_destination_operational_status(): void
    {
        [, $userA] = $this->createDestinationSetup('TEN-X1', 'Destinasi X1');
        [$tenantB, , $destB] = $this->createDestinationSetup('TEN-X2', 'Destinasi X2');

        $this->actingAs($userA)
            ->post(route('tenant.destinasi.operational-status', ['tenant' => $tenantB->code]), [
                'destination_id' => $destB->id,
                'operational_status' => 'closed',
            ])
            ->assertForbidden();

        $this->assertSame('open', $destB->fresh()->operational_status);
    }
}
