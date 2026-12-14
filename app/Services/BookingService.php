<?php

namespace App\Services;

use App\Contracts\TenantPaymentGateway;
use App\Data\PaymentChargeRequest;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Destination;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\RefundRequest;
use App\Models\Tenant;
use App\Models\TenantPaymentSetting;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    public const PAYMENT_WINDOW_MINUTES = 30;

    public const MAX_TICKETS_PER_BOOKING = 10;

    public const MAX_DAYS_AHEAD = 30;

    public const TIMEZONE = 'Asia/Jakarta';

    public function __construct(private PlatformCommissionService $platformCommissions) {}

    /**
     * Checkout: buat pesanan (menunggu pembayaran) beserta item dan tagihan QRIS.
     * Harga selalu diambil dari database, bukan dari input pengguna.
     *
     * @param  array{visit_date:string, customer_name:string, customer_email:string, customer_phone:string, quantities:array<int|string,mixed>}  $data
     */
    public function checkout(Destination $destination, array $data): Booking
    {
        $freshDestination = Destination::query()->findOrFail($destination->id);
        if ($freshDestination->isTemporarilyClosed()) {
            throw new DomainException(
                'Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.'
            );
        }

        $this->assertVisitDateIsValid($data['visit_date']);

        $quantities = collect($data['quantities'] ?? [])
            ->map(fn ($qty) => (int) $qty)
            ->filter(fn (int $qty) => $qty > 0);

        if ($quantities->isEmpty()) {
            throw new DomainException('Pilih minimal satu tiket.');
        }

        if ($quantities->sum() > self::MAX_TICKETS_PER_BOOKING) {
            throw new DomainException(
                'Maksimal '.self::MAX_TICKETS_PER_BOOKING.' tiket per pesanan.'
            );
        }

        return DB::transaction(function () use (
            $destination, $data, $quantities
        ) {
            // Kunci destinasi agar checkout bersamaan lebih terkendali.
            $lockedDestination = Destination::whereKey($destination->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDestination->isTemporarilyClosed()) {
                throw new DomainException(
                    'Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.'
                );
            }

            $tenant = Tenant::query()
                ->whereKey($lockedDestination->tenant_id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! $tenant->isActive()) {
                throw new DomainException('Destinasi ini belum tersedia untuk pemesanan.');
            }

            $ticketTypes = TicketType::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $lockedDestination->tenant_id)
                ->where('destination_id', $lockedDestination->id)
                ->where('is_available', true)
                ->whereIn('id', $quantities->keys()->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($ticketTypes->count() !== $quantities->count()) {
                throw new DomainException(
                    'Tiket tidak tersedia atau bukan milik destinasi ini.'
                );
            }

            $visitSlot = $this->getActiveVisitSlot(
                $lockedDestination,
                $data['visit_date']
            );

            $requestedTickets = $quantities->sum();

            if ($visitSlot->quota_remaining < $requestedTickets) {
                throw new DomainException(
                    'Kuota tiket untuk tanggal tersebut tidak mencukupi.'
                );
            }

            $lines = $quantities->map(function (int $qty, $typeId) use ($ticketTypes) {
                $price = (int) round((float) $ticketTypes[$typeId]->price);

                return [
                    'type' => $ticketTypes[$typeId],
                    'qty' => $qty,
                    'price' => $price,
                    'subtotal' => $price * $qty,
                ];
            });

            $total = $lines->sum('subtotal');

            $booking = Booking::create([
                'booking_code' => $this->generateBookingCode(),
                'customer_name' => $data['customer_name'],
                'customer_email' => strtolower($data['customer_email']),
                'customer_phone' => $data['customer_phone'],
                'visit_date' => $data['visit_date'],
                'total_amount' => $total,
                'status' => 'pending_payment',
                'expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
            ]);

            foreach ($lines as $line) {
                BookingItem::create([
                    'booking_id' => $booking->id,
                    'tenant_id' => $lockedDestination->tenant_id,
                    'ticket_type_id' => $line['type']->id,
                    'visit_slot_id' => $visitSlot->id,
                    'quantity' => $line['qty'],
                    'unit_price_snapshot' => $line['price'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            // Kurangi kuota dengan memastikan jumlahnya masih mencukupi.
            $affected = DB::table('visit_slots')
                ->where('id', $visitSlot->id)
                ->where('quota_remaining', '>=', $requestedTickets)
                ->decrement('quota_remaining', $requestedTickets);

            if ($affected !== 1) {
                throw new DomainException(
                    'Kuota tiket berubah. Silakan coba checkout kembali.'
                );
            }

            $reference = 'PAY-'.Str::upper(Str::random(12));

            $paymentSetting = TenantPaymentSetting::query()
                ->where('tenant_id', $lockedDestination->tenant_id)
                ->where('status', 'active')
                ->first();

            $qrisPayload = "QRIS-SIMULASI|{$reference}|{$booking->booking_code}|{$total}";
            $providerName = 'fake-qris-gateway';
            $providerReference = $reference;
            $qrCodeUrl = null;
            $expiresAt = $booking->expires_at->toDateTimeImmutable();

            $gateway = app(TenantPaymentGateway::class);
            $gatewayMode = config('services.payment_gateway');
            $hasTenantQris = filled($paymentSetting?->qris_payload);
            $useGateway = $gatewayMode === 'midtrans'
                || ($gatewayMode === 'static_qris' && $hasTenantQris);

            if (
                $gatewayMode === 'static_qris'
                && ! $hasTenantQris
                && ! app()->environment(['local', 'testing'])
            ) {
                throw new DomainException('Tenant belum memiliki QRIS pembayaran aktif.');
            }

            if ($useGateway) {
                $charge = $gateway->createQrisCharge(
                    $tenant,
                    new PaymentChargeRequest(
                        bookingId: $booking->id,
                        amountInRupiah: (int) round((float) $total),
                        reference: $reference,
                        expiresAt: $expiresAt,
                    ),
                );
                $qrisPayload = $charge->payload;
                $providerName = $gateway->name();
                $providerReference = $charge->providerReference;
                $qrCodeUrl = $charge->qrCodeUrl;
                $expiresAt = $charge->expiresAt;
            }

            $booking->update(['expires_at' => $expiresAt]);

            $payment = Payment::create([
                'booking_id' => $booking->id,
                'tenant_id' => $lockedDestination->tenant_id,
                'payment_reference' => $reference,
                'checkout_idempotency_key' => 'pay-init-'.$booking->id,
                'qris_payload' => $qrisPayload,
                'gross_amount' => $total,
                'expires_at' => $expiresAt,
                'status' => 'pending',
            ]);

            PaymentAttempt::create([
                'payment_id' => $payment->id,
                'provider_reference' => $providerReference,
                'qris_payload' => $qrisPayload,
                'qr_code_url' => $qrCodeUrl,
                'provider_name' => $providerName,
                'status' => 'pending',
                'expires_at' => $expiresAt,
            ]);

            return $booking;
        });
    }

    private function getActiveVisitSlot(
        Destination $destination,
        string $visitDate
    ): object {
        // Gunakan slot yang sudah ada untuk tanggal yang dipilih.
        $slot = DB::table('visit_slots')
            ->where('destination_id', $destination->id)
            ->whereDate('visit_date', $visitDate)
            ->lockForUpdate()
            ->first();

        if (! $slot) {
            throw new DomainException('Jadwal untuk tanggal tersebut belum dibuka.');
        }

        if (! (bool) $slot->is_active) {
            throw new DomainException('Jadwal untuk tanggal tersebut sedang ditutup.');
        }

        return $slot;
    }

    /**
     * Tandai pesanan lunas dan terbitkan tiket. Aman dipanggil berulang (idempoten),
     * sehingga cocok dipakai juga oleh webhook payment gateway nantinya.
     */
    public function markAsPaid(Booking $booking): Booking
    {
        return $this->completePayment($booking);
    }

    public function markAsManuallyPaid(Booking $booking, Tenant $tenant, User $user): Booking
    {
        return $this->completePayment($booking, [
            'tenant_id' => $tenant->id,
            'confirmed_by_user_id' => $user->id,
        ]);
    }

    /**
     * @param  array{tenant_id:int, confirmed_by_user_id:int}|null  $manualConfirmation
     */
    private function completePayment(Booking $booking, ?array $manualConfirmation = null): Booking
    {
        $result = DB::transaction(function () use ($booking, $manualConfirmation) {
            $booking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status === 'paid') {
                if ($manualConfirmation !== null) {
                    $payment = $booking->payment()->lockForUpdate()->first();
                    $hasManualConfirmation = $payment !== null
                        && $payment->events()
                            ->where('provider_event_id', 'manual-'.$payment->payment_reference)
                            ->exists();

                    if (! $hasManualConfirmation) {
                        throw new DomainException(
                            'Pembayaran ini tidak dikonfirmasi melalui QRIS statis.'
                        );
                    }
                }

                return ['expired' => false, 'booking' => $booking];
            }

            if ($this->expireLockedBookingIfNeeded($booking)) {
                return ['expired' => true, 'booking' => $booking->refresh()];
            }

            if ($booking->status !== 'pending_payment') {
                throw new DomainException(
                    'Pesanan ini sudah '.strtolower($booking->statusLabel())
                    .' dan tidak dapat dibayar.'
                );
            }

            $payment = $booking->payment()
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw new DomainException(
                    'Pembayaran pending tidak ditemukan untuk pesanan ini.'
                );
            }

            if ($manualConfirmation !== null) {
                $tenantId = $manualConfirmation['tenant_id'];
                $hasOnlyTenantItems = $booking->items()
                    ->where('tenant_id', $tenantId)
                    ->exists()
                    && ! $booking->items()
                        ->where('tenant_id', '!=', $tenantId)
                        ->exists();
                $hasPendingStaticAttempt = $payment->attempts()
                    ->where('provider_name', 'tenant-static-qris')
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->exists();

                if ((int) $payment->tenant_id !== $tenantId || ! $hasOnlyTenantItems) {
                    throw new DomainException(
                        'Pesanan ini tidak terkait dengan destinasi tenant Anda.'
                    );
                }

                if (! $hasPendingStaticAttempt) {
                    throw new DomainException(
                        'Konfirmasi manual hanya tersedia untuk pembayaran melalui QRIS statis.'
                    );
                }
            }

            $payment->update([
                'status' => 'paid',
            ]);

            $payment->attempts()
                ->where('status', 'pending')
                ->update(['status' => 'paid']);

            PaymentEvent::firstOrCreate(
                [
                    'payment_id' => $payment->id,
                    'provider_event_id' => 'paid-'.$payment->payment_reference,
                ],
                [
                    'event_type' => 'payment.confirmed',
                    'payload_json' => [
                        'booking_code' => $booking->booking_code,
                        'gross_amount' => (float) $payment->gross_amount,
                    ],
                    'signature' => null,
                    'processed_at' => now(),
                ],
            );

            if ($manualConfirmation !== null) {
                PaymentEvent::firstOrCreate(
                    [
                        'payment_id' => $payment->id,
                        'provider_event_id' => 'manual-'.$payment->payment_reference,
                    ],
                    [
                        'event_type' => 'payment.manually_confirmed',
                        'payload_json' => [
                            'booking_code' => $booking->booking_code,
                            'gross_amount' => (float) $payment->gross_amount,
                            'tenant_id' => $manualConfirmation['tenant_id'],
                            'confirmed_by_user_id' => $manualConfirmation['confirmed_by_user_id'],
                        ],
                        'signature' => null,
                        'processed_at' => now(),
                    ],
                );
            }

            $booking->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $this->issueTickets($booking);

            $this->platformCommissions->recordPaidBooking($booking);

            return ['expired' => false, 'booking' => $booking->refresh()];
        });

        // Exception dilempar setelah transaksi selesai agar status expired
        // dan pengembalian kuota tidak ikut dibatalkan.
        if ($result['expired']) {
            throw new DomainException(
                'Batas waktu pembayaran telah habis. Pesanan kedaluwarsa.'
            );
        }

        return $result['booking'];
    }

    /**
     * @param  array{refund_method: string, refund_provider: string, refund_account_holder: string, refund_account_identifier: string}|null  $refundDetails
     */
    public function cancel(Booking $booking, ?string $reason = null, ?array $refundDetails = null): Booking
    {
        $result = DB::transaction(function () use ($booking, $reason, $refundDetails) {
            $booking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->expireLockedBookingIfNeeded($booking)) {
                return ['expired' => true, 'booking' => $booking->refresh()];
            }

            if ($blocked = $booking->cancellationBlockedReason()) {
                throw new DomainException($blocked);
            }

            $wasPaid = $booking->status === 'paid';

            if ($wasPaid && $refundDetails === null) {
                throw new DomainException(
                    'Metode pengembalian dana wajib dipilih untuk pesanan yang sudah dibayar.'
                );
            }

            $booking->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $reason
                    ? Str::limit(trim($reason), 250, '')
                    : null,
            ]);

            if ($wasPaid) {
                $tenantIds = $booking->items()
                    ->select('tenant_id')
                    ->distinct()
                    ->pluck('tenant_id');

                RefundRequest::create([
                    'booking_id' => $booking->id,
                    'tenant_id' => $tenantIds->count() === 1 ? (int) $tenantIds->first() : null,
                    'method' => $refundDetails['refund_method'],
                    'provider' => $refundDetails['refund_provider'],
                    'account_holder' => $refundDetails['refund_account_holder'],
                    'account_identifier' => $refundDetails['refund_account_identifier'],
                    'refund_amount' => $booking->total_amount,
                    'status' => 'pending',
                ]);

                $this->platformCommissions->voidForCancelledBooking($booking);
            }

            $booking->tickets()->update(['status' => 'cancelled']);

            if (! $wasPaid) {
                $booking->payment()
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);

                $booking->payment()->first()?->attempts()
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);
            }

            $this->releaseQuotaForBooking($booking);

            return ['expired' => false, 'booking' => $booking->refresh()];
        });

        if ($result['expired']) {
            throw new DomainException(
                'Batas waktu pembayaran telah habis. Pesanan kedaluwarsa.'
            );
        }

        return $result['booking'];
    }

    /**
     * Ubah pesanan yang lewat batas waktu bayar menjadi kedaluwarsa.
     */
    public function expireIfNeeded(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking) {
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->expireLockedBookingIfNeeded($lockedBooking);
        });
    }

    public function expireFromPaymentProvider(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBooking->status === 'pending_payment') {
                $this->expirePendingBooking($lockedBooking);
            }
        });
    }

    public function failPaymentFromProvider(Booking $booking, string $reason): void
    {
        DB::transaction(function () use ($booking, $reason): void {
            $lockedBooking = Booking::whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->expireLockedBookingIfNeeded($lockedBooking)) {
                return;
            }

            if ($lockedBooking->status !== 'pending_payment') {
                return;
            }

            $lockedBooking->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => Str::limit(trim($reason), 250, ''),
            ]);

            $lockedBooking->payment()
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            $lockedBooking->payment()->first()?->attempts()
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            $this->releaseQuotaForBooking($lockedBooking);
        });
    }

    /**
     * Dipanggil ketika pesanan sudah dikunci dan berada dalam transaksi.
     */
    private function expireLockedBookingIfNeeded(Booking $booking): bool
    {
        if (
            $booking->status !== 'pending_payment'
            || ! $booking->expires_at
            || $booking->expires_at->isFuture()
        ) {
            return false;
        }

        $this->expirePendingBooking($booking);

        return true;
    }

    private function expirePendingBooking(Booking $booking): void
    {
        $booking->update(['status' => 'expired']);

        $booking->payment()
            ->where('status', 'pending')
            ->update(['status' => 'expired']);

        $payment = $booking->payment()->first();
        $payment?->attempts()
            ->where('status', 'pending')
            ->update(['status' => 'expired']);

        $this->releaseQuotaForBooking($booking);
    }

    /**
     * Kedaluwarsakan semua pesanan yang melewati batas waktu bayar. Mengembalikan jumlahnya.
     */
    public function expireOverdue(): int
    {
        $count = 0;

        Booking::where('status', 'pending_payment')
            ->where('expires_at', '<=', now())
            ->each(function (Booking $booking) use (&$count) {
                if ($this->expireIfNeeded($booking)) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Akses pesanan disimpan di session setelah checkout atau setelah lookup
     * (kode pesanan + email), karena tidak ada akun pelanggan.
     */
    public function grantAccess(Booking $booking): void
    {
        session()->push('booking_access', $booking->booking_code);
    }

    public function hasAccess(Booking $booking): bool
    {
        return in_array($booking->booking_code, session('booking_access', []), true);
    }

    /**
     * Kembalikan kuota untuk setiap slot yang dipesan.
     * Pemanggil harus sudah berada di dalam transaksi.
     */
    private function releaseQuotaForBooking(Booking $booking): void
    {
        $quantitiesBySlot = DB::table('booking_items')
            ->where('booking_id', $booking->id)
            ->select('visit_slot_id')
            ->selectRaw('SUM(quantity) AS total_quantity')
            ->groupBy('visit_slot_id')
            ->get();

        foreach ($quantitiesBySlot as $item) {
            $slot = DB::table('visit_slots')
                ->where('id', $item->visit_slot_id)
                ->lockForUpdate()
                ->first();

            if (! $slot) {
                continue;
            }

            $newRemaining = min(
                (int) $slot->quota_capacity,
                (int) $slot->quota_remaining + (int) $item->total_quantity
            );

            DB::table('visit_slots')
                ->where('id', $slot->id)
                ->update(['quota_remaining' => $newRemaining]);
        }
    }

    private function issueTickets(Booking $booking): void
    {
        $number = 1;

        foreach ($booking->items()->get() as $item) {
            for ($i = 0; $i < $item->quantity; $i++) {
                Ticket::create([
                    'booking_item_id' => $item->id,
                    'booking_id' => $booking->id,
                    'tenant_id' => $item->tenant_id,
                    'ticket_code' => $booking->booking_code.'-'.str_pad((string) $number++, 2, '0', STR_PAD_LEFT),
                    'status' => 'issued',
                    'visit_date' => $booking->visit_date,
                ]);
            }
        }
    }

    private function assertVisitDateIsValid(string $date): void
    {
        $today = Carbon::now(self::TIMEZONE)->startOfDay();
        $visit = Carbon::createFromFormat('Y-m-d', $date, self::TIMEZONE)->startOfDay();

        if ($visit->lt($today)) {
            throw new DomainException('Tanggal kunjungan tidak boleh sebelum hari ini.');
        }

        if ($visit->gt($today->copy()->addDays(self::MAX_DAYS_AHEAD))) {
            throw new DomainException('Tanggal kunjungan maksimal '.self::MAX_DAYS_AHEAD.' hari dari sekarang.');
        }
    }

    private function generateBookingCode(): string
    {
        do {
            $code = 'TIX-BWI-'.Carbon::now(self::TIMEZONE)->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Booking::where('booking_code', $code)->exists());

        return $code;
    }
}
