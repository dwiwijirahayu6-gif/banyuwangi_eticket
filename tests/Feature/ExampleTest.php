<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\TenantPaymentSetting;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    private int $destinationFixtureSequence = 0;

    private function createTestDestination(): array
    {
        $this->destinationFixtureSequence++;
        $slug = $this->destinationFixtureSequence === 1
            ? 'destinasi-pengujian'
            : 'destinasi-pengujian-'.$this->destinationFixtureSequence;

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant Pengujian',
            'code' => sprintf('TEST%03d', $this->destinationFixtureSequence),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $destinationId = DB::table('destinations')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Destinasi Pengujian',
            'slug' => $slug,
            'image' => null,
            'description' => 'Destinasi untuk pengujian',
            'location' => 'Banyuwangi',
            'operating_hours' => '08:00 - 16:00 WIB',
            'created_at' => now(),
        ]);

        $ticketTypeId = DB::table('ticket_types')->insertGetId([
            'tenant_id' => $tenantId,
            'destination_id' => $destinationId,
            'name' => 'Tiket Reguler',
            'price' => 25000,
            'created_at' => now(),
        ]);

        $today = now('Asia/Jakarta')->toDateString();

        DB::table('visit_slots')->insert([
            'tenant_id' => $tenantId,
            'destination_id' => $destinationId,
            'visit_date' => $today,
            'quota_capacity' => 100,
            'quota_remaining' => 100,
        ]);

        return [
            'destination' => Destination::findOrFail($destinationId),
            'tenant_id' => $tenantId,
            'ticket_type_id' => $ticketTypeId,
        ];
    }

    /**
     * @param  array{destination: Destination}  $data
     */
    private function createVisitSlot(array $data, string $visitDate, int $capacity = 100): void
    {
        DB::table('visit_slots')->insert([
            'tenant_id' => $data['tenant_id'],
            'destination_id' => $data['destination']->id,
            'visit_date' => $visitDate,
            'quota_capacity' => $capacity,
            'quota_remaining' => $capacity,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{visit_date: string, customer_name: string, customer_email: string, customer_phone: string, quantities: array<int, int>}
     */
    private function checkoutPayload(int $ticketTypeId, string $visitDate): array
    {
        return [
            'visit_date' => $visitDate,
            'customer_name' => 'Pengunjung Test',
            'customer_email' => 'test@example.com',
            'customer_phone' => '081234567890',
            'quantities' => [$ticketTypeId => 1],
        ];
    }

    public function test_checkout_rejects_missing_required_fields(): void
    {
        $data = $this->createTestDestination();

        $response = $this->from('/')->post(
            '/destinasi/destinasi-pengujian/checkout',
            []
        );

        $response->assertRedirect('/');
        $response->assertSessionHasErrors([
            'visit_date',
            'customer_name',
            'customer_email',
            'customer_phone',
            'quantities',
        ]);
    }

    public function test_checkout_creates_booking_payment_and_reduces_quota(): void
    {
        $data = $this->createTestDestination();

        $booking = app(BookingService::class)->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'TEST@EXAMPLE.COM',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $this->assertSame('pending_payment', $booking->status);
        $this->assertSame('test@example.com', $booking->customer_email);
        $this->assertEquals(50000, $booking->total_amount);

        $this->assertDatabaseHas('booking_items', [
            'booking_id' => $booking->id,
            'ticket_type_id' => $data['ticket_type_id'],
            'quantity' => 2,
            'unit_price_snapshot' => 25000,
            'subtotal' => 50000,
        ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'gross_amount' => 50000,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'visit_date' => now('Asia/Jakarta')->toDateString(),
            'quota_remaining' => 98,
        ]);
    }

    public function test_checkout_rejects_inactive_tenant_and_unavailable_ticket(): void
    {
        $inactiveTenantData = $this->createTestDestination();
        DB::table('tenants')
            ->where('id', $inactiveTenantData['tenant_id'])
            ->update(['status' => 'inactive']);

        $this->from('/')
            ->post(route('checkout.store', $inactiveTenantData['destination']), $this->checkoutPayload(
                $inactiveTenantData['ticket_type_id'],
                now('Asia/Jakarta')->toDateString(),
            ))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Destinasi ini belum tersedia untuk pemesanan.');

        $unavailableTicketData = $this->createTestDestination();
        DB::table('ticket_types')
            ->where('id', $unavailableTicketData['ticket_type_id'])
            ->update(['is_available' => false]);

        $this->from('/')
            ->post(route('checkout.store', $unavailableTicketData['destination']), $this->checkoutPayload(
                $unavailableTicketData['ticket_type_id'],
                now('Asia/Jakarta')->toDateString(),
            ))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Tiket tidak tersedia atau bukan milik destinasi ini.');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_checkout_rejects_closed_or_unconfigured_schedule(): void
    {
        $closedSlotData = $this->createTestDestination();
        DB::table('visit_slots')
            ->where('destination_id', $closedSlotData['destination']->id)
            ->update(['is_active' => false]);

        $this->from('/')
            ->post(route('checkout.store', $closedSlotData['destination']), $this->checkoutPayload(
                $closedSlotData['ticket_type_id'],
                now('Asia/Jakarta')->toDateString(),
            ))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Jadwal untuk tanggal tersebut sedang ditutup.');

        $missingSlotData = $this->createTestDestination();
        DB::table('visit_slots')
            ->where('destination_id', $missingSlotData['destination']->id)
            ->delete();

        $this->from('/')
            ->post(route('checkout.store', $missingSlotData['destination']), $this->checkoutPayload(
                $missingSlotData['ticket_type_id'],
                now('Asia/Jakarta')->toDateString(),
            ))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Jadwal untuk tanggal tersebut belum dibuka.');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_successful_payment_issues_tickets(): void
    {
        $data = $this->createTestDestination();

        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $paidBooking = $service->markAsPaid($booking);

        $this->assertSame('paid', $paidBooking->status);
        $this->assertNotNull($paidBooking->paid_at);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => 'paid',
        ]);

        $this->assertDatabaseCount('tickets', 2);
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseCount('payment_events', 1);

        $this->assertDatabaseHas('payment_attempts', [
            'provider_reference' => $booking->payment->payment_reference,
            'status' => 'paid',
        ]);

        $this->assertDatabaseHas('tickets', [
            'booking_id' => $booking->id,
            'status' => 'issued',
        ]);
    }

    public function test_repeated_payment_does_not_duplicate_tickets(): void
    {
        $data = $this->createTestDestination();

        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $service->markAsPaid($booking);
        $service->markAsPaid($booking->fresh());

        $this->assertDatabaseCount('tickets', 2);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'paid',
        ]);
    }

    public function test_cancelling_pending_booking_returns_quota(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'quota_remaining' => 98,
        ]);

        $cancelledBooking = $service->cancel($booking, 'Salah memilih tanggal');

        $this->assertSame('cancelled', $cancelledBooking->status);
        $this->assertNotNull($cancelledBooking->cancelled_at);
        $this->assertSame('Salah memilih tanggal', $cancelledBooking->cancel_reason);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'quota_remaining' => 100,
        ]);
    }

    public function test_expiring_pending_booking_returns_quota(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $booking->update([
            'expires_at' => now()->subMinute(),
        ]);

        $expired = $service->expireIfNeeded($booking->fresh());

        $this->assertTrue($expired);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'expired',
        ]);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => 'expired',
        ]);

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'quota_remaining' => 100,
        ]);
    }

    public function test_cancelled_booking_cannot_be_cancelled_twice(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $service->cancel($booking);

        $this->expectException(\DomainException::class);

        $service->cancel($booking->fresh());
    }

    public function test_paid_booking_can_be_cancelled_before_visit_date(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $visitDate = now('Asia/Jakarta')
            ->addDay()
            ->toDateString();
        $this->createVisitSlot($data, $visitDate);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => $visitDate,
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $booking = $service->markAsPaid($booking);

        $this->assertDatabaseCount('tickets', 2);

        $cancelledBooking = $service->cancel(
            $booking,
            'Perubahan rencana',
            [
                'refund_method' => 'bank_transfer',
                'refund_provider' => 'BCA',
                'refund_account_holder' => 'Pengunjung Test',
                'refund_account_identifier' => '1234567890',
            ],
        );

        $this->assertSame('cancelled', $cancelledBooking->status);
        $this->assertDatabaseHas('refund_requests', [
            'booking_id' => $booking->id,
            'tenant_id' => $data['tenant_id'],
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('platform_commissions', [
            'booking_item_id' => $booking->items()->value('id'),
            'status' => 'pending',
        ]);
        $this->assertNotNull($booking->items()->firstOrFail()->platformCommission?->voided_at);

        $this->assertDatabaseHas('tickets', [
            'booking_id' => $booking->id,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'visit_date' => $visitDate,
            'quota_remaining' => 100,
        ]);
    }

    public function test_paid_booking_cannot_be_cancelled_after_check_in(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $visitDate = now('Asia/Jakarta')->addDay()->toDateString();
        $this->createVisitSlot($data, $visitDate);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => $visitDate,
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $booking = $service->markAsPaid($booking);

        $ticket = $booking->tickets()->firstOrFail();
        $ticket->update(['status' => 'checked_in']);

        try {
            $service->cancel($booking->fresh());
            $this->fail('Pembatalan seharusnya ditolak karena tiket sudah digunakan.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString(
                'sudah digunakan',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'paid',
        ]);

        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $data['destination']->id,
            'visit_date' => $booking->visit_date->toDateString(),
            'quota_remaining' => 98,
        ]);
    }

    public function test_paid_booking_cannot_be_cancelled_on_visit_date(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ]
        );

        $booking = $service->markAsPaid($booking);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('paling lambat H-1');

        $service->cancel($booking);
    }

    public function test_payment_page_displays_tenant_uploaded_qris_image(): void
    {
        $data = $this->createTestDestination();
        $service = app(BookingService::class);
        $imagePath = 'tenant-qris/'.$data['tenant_id'].'/qris-test.png';

        TenantPaymentSetting::create([
            'tenant_id' => $data['tenant_id'],
            'merchant_name' => 'BANYUWUWANGI E-TICKET',
            'nmid' => 'ID1026661980718',
            'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
            'qris_image_path' => $imagePath,
            'mode' => 'static',
            'status' => 'active',
        ]);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ],
        );

        $service->grantAccess($booking);

        $this->get(route('payment.show', $booking))
            ->assertOk()
            ->assertSee($imagePath, false)
            ->assertSee('alt="QRIS BANYUWUWANGI E-TICKET"', false)
            ->assertSee(route('payment.qris.download', $booking), false);
    }

    public function test_customer_can_download_their_booking_tenant_qris_image(): void
    {
        Storage::fake('public');

        $data = $this->createTestDestination();
        $service = app(BookingService::class);
        $imagePath = 'tenant-qris/'.$data['tenant_id'].'/qris-merchant.png';

        Storage::disk('public')->put($imagePath, 'qris-image-bytes');
        TenantPaymentSetting::create([
            'tenant_id' => $data['tenant_id'],
            'merchant_name' => 'BANYUWUWANGI E-TICKET',
            'nmid' => 'ID1026661980718',
            'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
            'qris_image_path' => $imagePath,
            'mode' => 'static',
            'status' => 'active',
        ]);

        $booking = $service->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 2,
                ],
            ],
        );
        $service->grantAccess($booking);

        $response = $this->get(route('payment.qris.download', $booking));

        $response->assertOk();
        $this->assertStringContainsString(
            'attachment; filename=QRIS-'.$booking->booking_code.'.png',
            $response->headers->get('content-disposition'),
        );
    }

    public function test_customer_cannot_download_qris_for_an_unaccessed_booking(): void
    {
        Storage::fake('public');

        $data = $this->createTestDestination();
        $imagePath = 'tenant-qris/'.$data['tenant_id'].'/qris-merchant.png';
        Storage::disk('public')->put($imagePath, 'qris-image-bytes');

        TenantPaymentSetting::create([
            'tenant_id' => $data['tenant_id'],
            'merchant_name' => 'BANYUWUWANGI E-TICKET',
            'nmid' => 'ID1026661980718',
            'qris_payload' => '00020101021126510014testmerchant53033605403164006304ABCD',
            'qris_image_path' => $imagePath,
            'mode' => 'static',
            'status' => 'active',
        ]);

        $booking = app(BookingService::class)->checkout(
            $data['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Test',
                'customer_email' => 'test@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [
                    $data['ticket_type_id'] => 1,
                ],
            ],
        );

        $response = $this->get(route('payment.qris.download', $booking));

        $response->assertRedirect(route('bookings.lookup'));
    }
}
