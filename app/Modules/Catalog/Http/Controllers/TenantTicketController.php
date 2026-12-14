<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Catalog\Services\TicketStockService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class TenantTicketController extends Controller
{
    use AuthorizesRequests;

    public function index(Tenant $tenant): JsonResponse
    {
        // Global scope memfilter ke tenant aktif dari TenantContext
        $tickets = TicketType::query()->orderBy('category')->get();
        $tickets->each(fn (TicketType $ticket) => $ticket->setAttribute('name', $ticket->name ?: $ticket->category));

        return response()->json(['tenant' => $tenant->code, 'tickets' => $tickets]);
    }

    public function store(Request $request, Tenant $tenant, TicketStockService $stockService): JsonResponse
    {
        $this->authorize('create', TicketType::class);

        $data = $request->validate([
            'destination_id' => [
                'required',
                'integer',
                Rule::exists('destinations', 'id')->where('tenant_id', $tenant->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:1'],
            'stock_qty' => ['required', 'integer', 'min:0'],
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'is_available' => ['nullable', 'boolean'],
        ]);

        $destination = Destination::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->findOrFail($data['destination_id']);

        $ticket = DB::transaction(function () use ($tenant, $destination, $data, $stockService): TicketType {
            $ticket = new TicketType;
            $ticket->forceFill([
                'tenant_id' => $tenant->id,
                'destination_id' => $destination->id,
                'name' => $data['name'],
                'category' => $data['category'],
                'description' => $data['description'] ?? null,
                'price' => $data['price'],
                'prep_minutes' => $data['prep_minutes'] ?? 5,
                'stock_qty' => 0,
                'is_available' => (bool) ($data['is_available'] ?? true),
            ]);
            $ticket->save();

            if ((int) $data['stock_qty'] > 0) {
                $stockService->setQuantity(
                    $ticket,
                    (int) $data['stock_qty'],
                    (string) Str::uuid(),
                    'Stok awal tiket'
                );
            }

            return $ticket->refresh();
        });

        return response()->json(['ok' => true, 'ticket' => $ticket], 201);
    }

    public function show(Tenant $tenant, TicketType $ticketType): JsonResponse
    {
        $this->ensureTicketBelongsToTenant($tenant, $ticketType);
        $this->authorize('view', $ticketType);
        $ticketType->setAttribute('name', $ticketType->name ?: $ticketType->category);

        return response()->json($ticketType);
    }

    public function update(Request $request, Tenant $tenant, TicketType $ticketType, TicketStockService $stockService, AuditLogger $audit): JsonResponse
    {
        $this->ensureTicketBelongsToTenant($tenant, $ticketType);
        $this->authorize('update', $ticketType);

        $data = $request->validate([
            'destination_id' => [
                'sometimes',
                'integer',
                Rule::exists('destinations', 'id')->where('tenant_id', $tenant->id),
            ],
            'name' => ['sometimes', 'string', 'max:120'],
            'category' => ['sometimes', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['sometimes', 'numeric', 'min:1'],
            'stock_qty' => ['sometimes', 'integer', 'min:0'],
            'prep_minutes' => ['sometimes', 'integer', 'min:1', 'max:240'],
            'is_available' => ['sometimes', 'boolean'],
        ]);

        $before = $ticketType->only(['name', 'category', 'price', 'is_available', 'destination_id']);

        DB::transaction(function () use ($ticketType, $data, $stockService, $audit, $before, $tenant): void {
            $fields = collect($data)->only([
                'destination_id',
                'name',
                'category',
                'description',
                'price',
                'prep_minutes',
                'is_available',
            ])->all();

            if ($fields !== []) {
                $ticketType->forceFill($fields)->save();
            }

            if (array_key_exists('stock_qty', $data)) {
                $stockService->setQuantity(
                    $ticketType,
                    (int) $data['stock_qty'],
                    (string) Str::uuid(),
                    'Pembaruan kuota tiket'
                );
            }

            $audit->record(
                'ticket_type',
                $ticketType->id,
                'updated',
                $before,
                $ticketType->only(['name', 'category', 'price', 'is_available', 'destination_id']),
                $tenant->id
            );
        });

        $ticketType->refresh();

        return response()->json([
            'ok' => true,
            'is_available' => $ticketType->is_available,
            'ticket' => $ticketType,
        ]);
    }

    public function destroy(Tenant $tenant, TicketType $ticketType, AuditLogger $audit): JsonResponse
    {
        $this->ensureTicketBelongsToTenant($tenant, $ticketType);
        $this->authorize('delete', $ticketType);

        $ticketType->delete();

        $audit->record(
            'ticket_type',
            $ticketType->id,
            'deleted',
            ['name' => $ticketType->name],
            null,
            $tenant->id
        );

        return response()->json(['ok' => true]);
    }

    private function ensureTicketBelongsToTenant(Tenant $tenant, TicketType $ticketType): void
    {
        abort_unless((int) $ticketType->tenant_id === $tenant->id, 404);
    }
}
