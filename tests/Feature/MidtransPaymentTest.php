<?php

namespace Tests\Feature;

use App\Contracts\TenantPaymentGateway;
use App\Data\PaymentChargeRequest;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\Tenant;
use App\Services\BookingService;
use App\Services\MidtransTenantQrisGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.payment_gateway' => 'midtrans',
            'services.midtrans.enabled' => true,
            'services.midtrans.server_key' => 'sandbox-server-key',
            'services.midtrans.signature_secret_key' => 'sandbox-signature-secret',
            'services.midtrans.merchant_id' => 'MID-TEST-123',
            'services.midtrans.is_production' => false,
            'services.midtrans.base_url' => 'https://api.sandbox.midtrans.com',
        ]);

        $this->app->bind(TenantPaymentGateway::class, MidtransTenantQrisGateway::class);
    }

    public function test_gateway_creates_a_qris_charge_with_booking_expiry(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'midtrans-transaction-test',
                'expiry_time' => Carbon::now('Asia/Jakarta')->addMinutes(30)->format('Y-m-d H:i:s O'),
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-transaction-test/qr-code',
                    ],
                ],
            ], 201),
        ]);

        $expiresAt = Carbon::now()->addMinutes(30)->toDateTimeImmutable();
        $charge = app(MidtransTenantQrisGateway::class)->createQrisCharge(
            new Tenant,
            new PaymentChargeRequest(
                bookingId: 1,
                amountInRupiah: 25000,
                reference: 'PAY-TEST123',
                expiresAt: $expiresAt,
            ),
        );

        $this->assertSame('midtrans-transaction-test', $charge->providerReference);
        $this->assertSame(
            'https://api.sandbox.midtrans.com/v2/qris/midtrans-transaction-test/qr-code',
            $charge->qrCodeUrl,
        );
        $this->assertSame('', $charge->payload);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
                && $request->data()['payment_type'] === 'qris'
                && $request->data()['transaction_details'] === [
                    'order_id' => 'PAY-TEST123',
                    'gross_amount' => 25000,
                ]
                && $request->data()['custom_expiry']['unit'] === 'minute'
                && $request->data()['custom_expiry']['expiry_duration'] > 0
                && $request->hasHeader(
                    'Authorization',
                    'Basic '.base64_encode('sandbox-server-key:'),
                );
        });
    }

    public function test_customer_can_view_and_download_the_midtrans_qr_image(): void
    {
        $this->fakeMidtransApi();
        $booking = $this->createMidtransBooking();
        $session = ['booking_access' => [$booking->booking_code]];

        $this->withSession($session)
            ->get(route('payment.show', $booking))
            ->assertOk()
            ->assertSee(route('payment.qris.image', $booking))
            ->assertSee('QR ini berasal dari Midtrans Sandbox')
            ->assertDontSee('Simulasikan Pembayaran Berhasil');

        $this->withSession($session)
            ->get(route('payment.qris.image', $booking))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertSee('midtrans-qr-image');

        $this->withSession($session)
            ->get(route('payment.qris.download', $booking))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="QRIS-'.$booking->booking_code.'.png"')
            ->assertSee('midtrans-qr-image');

        $this->get(route('api.payments.qris-image', [
            'payment_reference' => $booking->payment->payment_reference,
            'booking_code' => $booking->booking_code,
            'email' => $booking->customer_email,
        ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertSee('midtrans-qr-image');
    }

    public function test_signed_settlement_is_idempotent_and_issues_tickets_once(): void
    {
        $this->fakeMidtransApi();
        $booking = $this->createMidtransBooking();
        $notification = $this->notificationFor($booking);

        $this->postJson(route('api.webhooks.midtrans'), $notification)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->postJson(route('api.webhooks.midtrans'), $notification)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $booking->payment->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('payment_events', 2);

        $this->getJson(route('api.payments.show', [
            'payment_reference' => $booking->payment->payment_reference,
            'booking_code' => $booking->booking_code,
            'email' => $booking->customer_email,
        ]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.booking_status', 'paid');
    }

    public function test_webhook_rejects_bad_signatures_and_mismatched_amounts(): void
    {
        $this->fakeMidtransApi();
        $booking = $this->createMidtransBooking();

        $invalidSignature = $this->notificationFor($booking);
        $invalidSignature['signature_key'] = 'invalid';

        $this->postJson(route('api.webhooks.midtrans'), $invalidSignature)
            ->assertForbidden();

        $wrongAmount = $this->notificationFor($booking, ['gross_amount' => '1.00']);
        $this->postJson(route('api.webhooks.midtrans'), $wrongAmount)
            ->assertUnprocessable();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'pending_payment',
        ]);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_signed_expire_and_deny_notifications_release_reserved_quota(): void
    {
        $this->fakeMidtransApi();
        $expiredBooking = $this->createMidtransBooking();
        $deniedBooking = $this->createMidtransBooking();

        $this->postJson(
            route('api.webhooks.midtrans'),
            $this->notificationFor($expiredBooking, [
                'status_code' => '202',
                'transaction_status' => 'expire',
            ]),
        )->assertOk();

        $this->postJson(
            route('api.webhooks.midtrans'),
            $this->notificationFor($deniedBooking, [
                'status_code' => '202',
                'transaction_status' => 'deny',
            ]),
        )->assertOk();

        $this->assertDatabaseHas('bookings', [
            'id' => $expiredBooking->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $expiredBooking->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $deniedBooking->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $deniedBooking->id,
            'status' => 'failed',
        ]);

        foreach ([$expiredBooking, $deniedBooking] as $booking) {
            $slotId = DB::table('booking_items')
                ->where('booking_id', $booking->id)
                ->value('visit_slot_id');

            $this->assertDatabaseHas('visit_slots', [
                'id' => $slotId,
                'quota_remaining' => 20,
            ]);
        }
    }

    public function test_failed_midtrans_charge_does_not_keep_a_booking_or_reserved_quota(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '500',
            ], 500),
        ]);
        $destinationData = $this->createTestDestination();

        $this->from('/')
            ->post(route('checkout.store', $destinationData['destination']), [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Midtrans',
                'customer_email' => 'midtrans@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [$destinationData['ticket_type_id'] => 1],
            ])
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Midtrans gagal membuat tagihan QRIS. Silakan coba kembali.');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('visit_slots', [
            'destination_id' => $destinationData['destination']->id,
            'quota_remaining' => 20,
        ]);
    }

    private function fakeMidtransApi(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'midtrans-transaction-test',
                'expiry_time' => Carbon::now('Asia/Jakarta')->addMinutes(30)->format('Y-m-d H:i:s O'),
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-transaction-test/qr-code',
                    ],
                ],
            ], 201),
            'api.sandbox.midtrans.com/v2/qris/midtrans-transaction-test/qr-code' => Http::response(
                'midtrans-qr-image',
                200,
                ['Content-Type' => 'image/png'],
            ),
        ]);
    }

    private function createMidtransBooking(): Booking
    {
        $destinationData = $this->createTestDestination();

        return app(BookingService::class)->checkout(
            $destinationData['destination'],
            [
                'visit_date' => now('Asia/Jakarta')->toDateString(),
                'customer_name' => 'Pengunjung Midtrans',
                'customer_email' => 'midtrans@example.com',
                'customer_phone' => '081234567890',
                'quantities' => [$destinationData['ticket_type_id'] => 1],
            ],
        );
    }

    /**
     * @return array{destination: Destination, ticket_type_id: int}
     */
    private function createTestDestination(): array
    {
        $sequence = DB::table('tenants')->count() + 1;
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant Midtrans',
            'code' => sprintf('MID%03d', $sequence),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $destinationId = DB::table('destinations')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Destinasi Midtrans',
            'slug' => 'destinasi-midtrans-'.$sequence,
            'image' => null,
            'description' => 'Destinasi pengujian Midtrans',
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

        DB::table('visit_slots')->insert([
            'tenant_id' => $tenantId,
            'destination_id' => $destinationId,
            'visit_date' => now('Asia/Jakarta')->toDateString(),
            'quota_capacity' => 20,
            'quota_remaining' => 20,
            'is_active' => true,
        ]);

        return [
            'destination' => Destination::findOrFail($destinationId),
            'ticket_type_id' => $ticketTypeId,
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function notificationFor(Booking $booking, array $overrides = []): array
    {
        $notification = array_merge([
            'order_id' => $booking->payment->payment_reference,
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'signature_key' => '',
            'transaction_id' => 'midtrans-transaction-test',
            'transaction_status' => 'settlement',
            'merchant_id' => 'MID-TEST-123',
            'payment_type' => 'qris',
            'currency' => 'IDR',
            'fraud_status' => 'accept',
        ], $overrides);

        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code']
                .$notification['gross_amount'].config('services.midtrans.signature_secret_key'),
        );

        return $notification;
    }
}
