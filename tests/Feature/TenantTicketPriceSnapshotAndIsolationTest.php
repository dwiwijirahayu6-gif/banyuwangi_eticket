<?php

namespace Tests\Feature;

use App\Models\BookingItem;
use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\VisitSlot;
use App\Services\BookingService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TenantTicketPriceSnapshotAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Tenant, 1: User, 2: Destination} */
    private function createTenantSetup(string $code): array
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
            'name' => 'Destinasi '.$code,
            'slug' => 'destinasi-'.strtolower($code),
            'operating_hours' => '08:00 - 17:00 WIB',
        ]);

        VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => now('Asia/Jakarta')->toDateString(),
            'quota_capacity' => 100,
            'quota_remaining' => 100,
            'is_active' => true,
        ]);

        return [$tenant, $user, $destination];
    }

    public function test_updating_ticket_master_price_preserves_existing_booking_price_snapshot(): void
    {
        [$tenant, $user, $destination] = $this->createTenantSetup('TEN-SNAP');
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

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('name', 'Tiket Wisatawan Lokal')
            ->set('category', 'Tiket Wisatawan Lokal')
            ->set('basePrice', 20000)
            ->set('stockQty', 50)
            ->set('isAvailable', true)
            ->call('createTicket')
            ->assertHasNoErrors();

        $ticket = TicketType::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->firstOrFail();

        $booking = app(BookingService::class)->checkout($destination, [
            'visit_date' => $visitDate,
            'customer_name' => 'Siti Pembeli',
            'customer_email' => 'siti@example.test',
            'customer_phone' => '081234567890',
            'quantities' => [$ticket->id => 2],
        ]);

        $itemBefore = BookingItem::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertEquals(20000, (float) $itemBefore->unit_price_snapshot);
        $this->assertEquals(40000, (float) $itemBefore->subtotal);

        // Tenant memperbarui harga tiket di master data menjadi Rp 35.000
        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->call('edit', $ticket->id)
            ->set('basePrice', 35000)
            ->call('updateTicket')
            ->assertHasNoErrors();

        $this->assertEquals(35000, (float) $ticket->fresh()->price);

        // Snapshot harga di transaksi lama tetap Rp 20.000
        $itemAfter = $itemBefore->fresh();
        $this->assertEquals(20000, (float) $itemAfter->unit_price_snapshot);
        $this->assertEquals(40000, (float) $itemAfter->subtotal);
    }

    public function test_disabled_ticket_cannot_be_checked_out(): void
    {
        [$tenant, $user, $destination] = $this->createTenantSetup('TEN-OFF');

        $ticket = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Mancanegara',
            'category' => 'Tiket Wisatawan Mancanegara',
            'price' => 100000,
            'stock_qty' => 30,
            'is_available' => false,
        ]);

        $this->expectException(DomainException::class);

        app(BookingService::class)->checkout($destination, [
            'visit_date' => now('Asia/Jakarta')->toDateString(),
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.test',
            'customer_phone' => '081234567890',
            'quantities' => [$ticket->id => 1],
        ]);
    }

    public function test_tenant_cannot_view_or_modify_another_tenants_ticket(): void
    {
        [$tenantA, $userA] = $this->createTenantSetup('TEN-A1');
        [$tenantB, , $destB] = $this->createTenantSetup('TEN-B1');

        $ticketB = TicketType::create([
            'tenant_id' => $tenantB->id,
            'destination_id' => $destB->id,
            'name' => 'Tiket Rahasia B',
            'category' => 'Tiket Masuk',
            'price' => 45000,
            'stock_qty' => 25,
            'is_available' => true,
        ]);

        $this->actingAs($userA)
            ->getJson(route('tenant.ticket-types.show', ['tenant' => $tenantA->code, 'ticketType' => $ticketB->id]))
            ->assertNotFound();

        $this->actingAs($userA)
            ->patchJson(route('tenant.ticket-types.update', ['tenant' => $tenantA->code, 'ticketType' => $ticketB->id]), [
                'price' => 1000,
            ])
            ->assertNotFound();

        $this->actingAs($userA)
            ->deleteJson(route('tenant.ticket-types.destroy', ['tenant' => $tenantA->code, 'ticketType' => $ticketB->id]))
            ->assertNotFound();

        $this->assertEquals(45000, (float) $ticketB->fresh()->price);
    }
}
