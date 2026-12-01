<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Modules\Ticketing\Services\TicketValidationService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantTicketApiController extends Controller
{
    private function resolveTenant(string $tenant): Tenant
    {
        return Tenant::query()
            ->where('code', $tenant)
            ->orWhere('id', $tenant)
            ->firstOrFail();
    }

    public function search(
        Request $request,
        string $tenant,
        TicketValidationService $service
    ): JsonResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:150'],
        ]);

        $tenantModel = $this->resolveTenant($tenant);

        $tickets = $service->search(
            (int) $tenantModel->id,
            $validated['code']
        );

        return response()->json([
            'success' => true,
            'message' => $tickets->isEmpty()
                ? 'Tiket tidak ditemukan.'
                : 'Data tiket berhasil ditemukan.',
            'data' => $tickets->map(function ($ticket) {
                return [
                    'id' => $ticket->id,
                    'ticket_code' => $ticket->ticket_code,
                    'status' => $ticket->status,
                    'visit_date' => $ticket->visit_date,
                    'booking' => [
                        'booking_code' => $ticket->booking?->booking_code,
                        'booking_status' => $ticket->booking?->status,
                    ],
                    'ticket_type' => $ticket->bookingItem?->ticketType?->name,
                    'verified_by' => $ticket->verifiedBy?->name,
                ];
            })->values(),
        ], 200);
    }

    public function verify(
        Request $request,
        string $tenant,
        int $ticket,
        TicketValidationService $service
    ): JsonResponse {
        $tenantModel = $this->resolveTenant($tenant);

        try {
            $verifiedTicket = $service->verifyEntrance(
                (int) $tenantModel->id,
                $ticket,
                (int) $request->user()->id
            );
        } catch (DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Tiket berhasil diverifikasi. Pengunjung dapat masuk.',
            'data' => [
                'ticket_id' => $verifiedTicket->id,
                'ticket_code' => $verifiedTicket->ticket_code,
                'status' => $verifiedTicket->status,
                'visit_date' => $verifiedTicket->visit_date,
                'verified_by' => $verifiedTicket->verifiedBy?->name,
                'booking_code' => $verifiedTicket->booking?->booking_code,
            ],
        ], 200);
    }
}