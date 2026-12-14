<?php

namespace App\Modules\Ticketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RefundRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookingService;
use App\Services\ProcessRefund;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenantReservationController extends Controller
{
    use AuthorizesRequests;

    public function refunds(Tenant $tenant): View
    {
        $refundRequests = RefundRequest::query()
            ->where('tenant_id', $tenant->id)
            ->with(['booking', 'processedBy'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(15);

        return view('ticketing::tenant.reservations.refunds', [
            'tenant' => $tenant,
            'refundRequests' => $refundRequests,
        ]);
    }

    public function index(Request $request, Tenant $tenant): View
    {
        $search = trim((string) $request->get('search'));
        $visitDate = $request->get('visit_date');
        $paymentStatus = $request->get('status');
        $ticketStatus = $request->get('ticket_status');

        $query = Booking::query()
            ->whereHas('items', fn ($q) => $q->where('tenant_id', $tenant->id))
            ->with(['items' => function ($q) use ($tenant) {
                $q->where('tenant_id', $tenant->id)->with('ticketType');
            }, 'tickets' => function ($q) use ($tenant) {
                $q->where('tenant_id', $tenant->id);
            }]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('booking_code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        if ($visitDate) {
            $query->whereDate('visit_date', $visitDate);
        }

        if ($paymentStatus) {
            $query->where('status', $paymentStatus);
        }

        if ($ticketStatus) {
            if ($ticketStatus === 'used') {
                $query->whereHas('tickets', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'checked_in'));
            } elseif ($ticketStatus === 'unused') {
                $query->whereDoesntHave('tickets', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'checked_in'));
            }
        }

        $bookings = $query->latest('id')->paginate(15)->withQueryString();

        return view('ticketing::tenant.reservations.index', [
            'tenant' => $tenant,
            'bookings' => $bookings,
            'search' => $search,
            'visitDate' => $visitDate,
            'paymentStatus' => $paymentStatus,
            'ticketStatus' => $ticketStatus,
        ]);
    }

    public function show(Tenant $tenant, Booking $booking): View
    {
        // Isolasi ketat: pastikan booking memiliki item untuk tenant ini
        $hasItem = $booking->items()->where('tenant_id', $tenant->id)->exists();
        abort_unless($hasItem, 404);

        // Hanya load items dan tickets milik tenant ini
        $booking->load([
            'items' => fn ($q) => $q->where('tenant_id', $tenant->id)->with('ticketType'),
            'tickets' => fn ($q) => $q->where('tenant_id', $tenant->id)->with('verifiedBy'),
            'payment.attempts',
        ]);

        $tenantSubtotal = (float) $booking->items->sum('subtotal');
        $manualQrisAttempt = $booking->payment?->attempts
            ->where('provider_name', 'tenant-static-qris')
            ->where('status', 'pending')
            ->isNotEmpty() ?? false;
        $refundRequest = $booking->refundRequest()
            ->where('tenant_id', $tenant->id)
            ->with('processedBy')
            ->first();

        return view('ticketing::tenant.reservations.show', [
            'tenant' => $tenant,
            'booking' => $booking,
            'tenantSubtotal' => $tenantSubtotal,
            'refundRequest' => $refundRequest,
            'canManuallyConfirmPayment' => $booking->status === 'pending_payment'
                && $manualQrisAttempt
                && (auth()->user()?->can('managePayment', $tenant) ?? false),
        ]);
    }

    public function processRefund(
        Request $request,
        Tenant $tenant,
        Booking $booking,
        ProcessRefund $processor,
    ): RedirectResponse {
        $this->authorize('managePayment', $tenant);

        abort_unless(
            $booking->items()->where('tenant_id', $tenant->id)->exists(),
            404,
        );

        $refundRequest = $booking->refundRequest()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $validated = $request->validate([
            'transfer_reference' => ['required', 'string', 'max:150'],
        ], [
            'transfer_reference.required' => 'Nomor referensi transfer refund wajib diisi.',
            'transfer_reference.max' => 'Nomor referensi transfer maksimal 150 karakter.',
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $processor->handle($refundRequest, $user, $validated['transfer_reference']);
        } catch (DomainException $exception) {
            return redirect()
                ->route('tenant.reservasi.show', [
                    'tenant' => $tenant->code,
                    'booking' => $booking->booking_code,
                ])
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ])
            ->with('success', 'Refund ditandai selesai. Dana harus sudah ditransfer sebelum status ini disimpan.');
    }

    public function confirmPayment(
        Request $request,
        Tenant $tenant,
        Booking $booking,
        BookingService $service,
    ): RedirectResponse {
        $this->authorize('managePayment', $tenant);

        abort_unless(
            $booking->items()->where('tenant_id', $tenant->id)->exists(),
            404,
        );

        $payment = $booking->payment()->first();
        abort_unless($payment && (int) $payment->tenant_id === $tenant->id, 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $service->markAsManuallyPaid($booking, $tenant, $user);
        } catch (DomainException $exception) {
            return redirect()
                ->route('tenant.reservasi.show', [
                    'tenant' => $tenant->code,
                    'booking' => $booking->booking_code,
                ])
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('tenant.reservasi.show', [
                'tenant' => $tenant->code,
                'booking' => $booking->booking_code,
            ])
            ->with('success', 'Pembayaran dikonfirmasi dan tiket digital telah diterbitkan.');
    }
}
