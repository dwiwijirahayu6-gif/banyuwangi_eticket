<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * UC-13 Kelola Tiket (kategori, harga, validasi per kolom, ubah, soft delete, cari/saring)
 * dan UC-14 Tandai Tiket Habis (sakelar satu ketukan).
 */
class TicketManagerUseCaseTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Tenant, 1: User, 2: Destination} */
    private function tenantWithMember(): array
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $user = User::factory()->create([
            'role' => 'tenant_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);
        $dest = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Taman Nasional Baluran',
            'slug' => 'tn-baluran',
            'operating_hours' => '07:30 - 16:00 WIB',
        ]);

        return [$tenant, $user, $dest];
    }

    public function test_ticket_details_can_be_saved_without_a_ticket_photo_upload(): void
    {
        [$tenant, $user, $dest] = $this->tenantWithMember();

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->assertSee('Foto Tiket/Atraksi')
            ->assertSee('type="file"', false)
            ->set('description', 'Tiket masuk area savana dan pantai bama')
            ->set('category', 'Tiket Masuk')
            ->set('basePrice', 30000)
            ->set('prepMinutes', 5)
            ->call('createTicket')
            ->assertHasNoErrors();

        $ticket = TicketType::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('description', 'Tiket masuk area savana dan pantai bama')
            ->firstOrFail();
        $this->assertSame('Tiket Masuk', $ticket->name);
        $this->assertSame('Tiket masuk area savana dan pantai bama', $ticket->description);
        $this->assertSame(5, $ticket->prep_minutes);
        $this->assertNull($ticket->photo_path);
    }

    public function test_validation_errors_are_per_field_and_input_is_kept(): void
    {
        [$tenant, $user] = $this->tenantWithMember();

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('category', '')
            ->set('basePrice', 0)
            ->call('createTicket')
            ->assertHasErrors(['basePrice' => 'min', 'category' => 'required'])
            ->assertSet('category', '');
    }

    public function test_edit_updates_ticket_and_delete_is_soft(): void
    {
        [$tenant, $user, $dest] = $this->tenantWithMember();
        $ticket = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $dest->id,
            'name' => 'Tiket Parkir Mobil',
            'category' => 'Parkir & Fasilitas',
            'price' => 10000,
            'stock_qty' => 50,
            'prep_minutes' => 2,
            'is_available' => true,
            'photo_path' => 'tenant-tickets/legacy-ticket-photo.webp',
        ]);

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->call('edit', $ticket->id)
            ->assertSet('category', 'Parkir & Fasilitas')
            ->set('name', 'Tiket Parkir Baru')
            ->set('basePrice', 15000)
            ->call('updateTicket')
            ->assertHasNoErrors()
            ->call('deleteTicket', $ticket->id);

        $updatedTicket = TicketType::withTrashed()->withoutGlobalScope('tenant')->find($ticket->id);
        $this->assertSame(15000, (int) $updatedTicket->price);
        $this->assertSame('Tiket Parkir Baru', $updatedTicket->name);
        $this->assertSame('tenant-tickets/legacy-ticket-photo.webp', $updatedTicket->photo_path);
        $this->assertSoftDeleted('ticket_types', ['id' => $ticket->id]);
    }

    public function test_search_and_category_filter_and_one_tap_toggle(): void
    {
        [$tenant, $user, $dest] = $this->tenantWithMember();
        $reguler = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $dest->id,
            'name' => 'Tiket Masuk Domestik',
            'category' => 'Tiket Masuk',
            'price' => 25000,
            'stock_qty' => 100,
            'is_available' => true,
        ]);
        $parkir = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $dest->id,
            'name' => 'Parkir Bus',
            'category' => 'Parkir & Fasilitas',
            'price' => 20000,
            'stock_qty' => 10,
            'is_available' => true,
        ]);

        $component = Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('search', 'Tiket Masuk')->assertSee('Rp 25.000')->assertDontSee('Rp 20.000')
            ->set('search', '')->set('filterCategory', 'Parkir & Fasilitas')->assertSee('Rp 20.000')->assertDontSee('Rp 25.000')
            ->set('filterCategory', null)
            ->call('toggle', $reguler->id);

        $this->assertFalse($reguler->fresh()->is_available);
        $component->assertSee('HABIS');
    }
}
