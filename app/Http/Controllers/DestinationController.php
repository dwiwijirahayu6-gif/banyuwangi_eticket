<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Models\VisitSlot;
use App\Services\BookingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class DestinationController extends Controller
{
    // Halaman "Informasi Tiket": harga, jam buka, dan ketentuan semua destinasi aktif.
    public function index(): View
    {
        $destinations = Destination::query()
            ->whereHas('tenant', fn (Builder $query) => $query->where('status', 'active'))
            ->with([
                'tenant',
                'ticketTypes' => fn ($query) => $query->where('is_available', true),
            ])
            ->orderBy('name')
            ->get();

        return view('destinations.index', [
            'destinations' => $destinations,
            'paymentWindow' => BookingService::PAYMENT_WINDOW_MINUTES,
            'maxTickets' => BookingService::MAX_TICKETS_PER_BOOKING,
        ]);
    }

    // Detail destinasi sekaligus formulir checkout.
    public function show(Destination $destination): View
    {
        $tenant = $destination->tenant;
        abort_unless($tenant?->isActive(), 404);

        $destination->load([
            'tenant',
            'ticketTypes' => fn ($query) => $query->where('is_available', true),
        ]);

        $minDate = now(BookingService::TIMEZONE)->toDateString();
        $maxDate = now(BookingService::TIMEZONE)
            ->addDays(BookingService::MAX_DAYS_AHEAD)
            ->toDateString();

        $availableVisitSlots = VisitSlot::query()
            ->where('tenant_id', $tenant->id)
            ->where('destination_id', $destination->id)
            ->where('is_active', true)
            ->where('quota_remaining', '>', 0)
            ->whereBetween('visit_date', [$minDate, $maxDate])
            ->orderBy('visit_date')
            ->get();

        return view('destinations.show', [
            'destination' => $destination,
            'availableVisitSlots' => $availableVisitSlots,
            'maxTickets' => BookingService::MAX_TICKETS_PER_BOOKING,
            'paymentWindow' => BookingService::PAYMENT_WINDOW_MINUTES,
        ]);
    }
}
