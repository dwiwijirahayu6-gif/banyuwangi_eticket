<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingTicketPdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_with_booking_access_can_download_paid_tickets_as_a_pdf(): void
    {
        $booking = $this->createBooking();
        $session = ['booking_access' => [$booking->booking_code]];

        $this->withSession($session)
            ->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee(route('bookings.tickets.pdf', $booking))
            ->assertSee('Unduh QR (JPG)');

        $response = $this->withSession($session)
            ->get(route('bookings.tickets.pdf', $booking));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('E-Tiket-'.$booking->booking_code.'.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_customer_without_booking_access_is_redirected_from_the_pdf(): void
    {
        $booking = $this->createBooking();

        $this->get(route('bookings.tickets.pdf', $booking))
            ->assertRedirect(route('bookings.lookup'))
            ->assertSessionHas('error');
    }

    public function test_pending_booking_cannot_download_an_e_ticket_pdf(): void
    {
        $booking = $this->createBooking(paid: false);

        $this->withSession(['booking_access' => [$booking->booking_code]])
            ->get(route('bookings.tickets.pdf', $booking))
            ->assertNotFound();
    }

    private function createBooking(bool $paid = true): Booking
    {
        config(['services.payment_gateway' => 'static_qris']);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant E-Tiket',
            'code' => 'PDFTEST',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $destinationId = DB::table('destinations')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Pantai PDF Test',
            'slug' => 'pantai-pdf-test',
            'operating_hours' => '08:00 - 16:00 WIB',
            'created_at' => now(),
        ]);
        $ticketTypeId = DB::table('ticket_types')->insertGetId([
            'tenant_id' => $tenantId,
            'destination_id' => $destinationId,
            'name' => 'Tiket Reguler',
            'category' => 'Reguler',
            'price' => 25000,
            'created_at' => now(),
        ]);
        $visitDate = now('Asia/Jakarta')->toDateString();
        DB::table('visit_slots')->insert([
            'tenant_id' => $tenantId,
            'destination_id' => $destinationId,
            'visit_date' => $visitDate,
            'quota_capacity' => 10,
            'quota_remaining' => 10,
            'is_active' => true,
        ]);

        $booking = app(BookingService::class)->checkout(
            Destination::findOrFail($destinationId),
            [
                'visit_date' => $visitDate,
                'customer_name' => 'Pelanggan PDF',
                'customer_email' => 'pdf@example.test',
                'customer_phone' => '081234567890',
                'quantities' => [$ticketTypeId => 2],
            ],
        );

        return $paid
            ? app(BookingService::class)->markAsPaid($booking)
            : $booking;
    }
}
