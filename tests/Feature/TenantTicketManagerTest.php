<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TenantTicketManagerTest extends TestCase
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
            'name' => 'Pantai Pulau Merah',
            'slug' => 'pantai-pulau-merah',
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);

        return [$tenant, $user, $dest];
    }

    public function test_ticket_manager_page_renders_catalog_module_component(): void
    {
        [$tenant, $user] = $this->tenantWithMember();

        $this->actingAs($user)
            ->get(route('tenant.ticket-manager', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertDontSee('Akun Pengelola')
            ->assertSee('Kelola Tiket Wisata')
            ->assertSee('Kategori Tiket')
            ->assertDontSee('Nama Tiket')
            ->assertDontSee('Kuota / Stok Harian')
            ->assertDontSee('Foto Tiket/Atraksi')
            ->assertDontSee('type="file"', false)
            ->assertSeeLivewire('catalog::ticket-manager');
    }

    public function test_member_creates_ticket_with_tenant_id_from_context(): void
    {
        [$tenant, $user, $dest] = $this->tenantWithMember();

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('category', 'Tiket Masuk')
            ->set('basePrice', 20000)
            ->set('prepMinutes', 5)
            ->call('createTicket')
            ->assertHasNoErrors();

        $ticket = TicketType::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('destination_id', $dest->id)
            ->where('category', 'Tiket Masuk')
            ->firstOrFail();
        $this->assertSame($tenant->id, $ticket->tenant_id, 'tenant_id harus berasal dari context, bukan input klien');
        $this->assertSame(20000, (int) $ticket->price);
        $this->assertSame('Tiket Masuk', $ticket->name);
    }

    public function test_member_cannot_create_duplicate_ticket_category_for_destination(): void
    {
        [$tenant, $user, $destination] = $this->tenantWithMember();
        TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk',
            'category' => 'Tiket Masuk',
            'price' => 20000,
        ]);

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('category', 'Tiket Masuk')
            ->set('basePrice', 25000)
            ->call('createTicket')
            ->assertHasErrors(['category' => 'unique'])
            ->assertSee('Kategori tiket sudah digunakan pada destinasi ini.');

        $this->assertDatabaseCount('ticket_types', 1);
    }

    public function test_user_with_legacy_tenant_id_can_open_manager_and_save_ticket_price(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Air Terjun Lider',
            'slug' => 'air-terjun-lider',
            'operating_hours' => '07:00 - 17:00 WIB',
        ]);

        $this->actingAs($user)
            ->get(route('tenant.ticket-manager', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertSeeLivewire('catalog::ticket-manager');

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->set('category', 'Tiket Masuk')
            ->set('basePrice', 35000)
            ->set('prepMinutes', 5)
            ->call('createTicket')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('ticket_types', [
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk',
            'category' => 'Tiket Masuk',
            'price' => 35000,
        ]);
    }

    public function test_toggle_availability_is_audited(): void
    {
        [$tenant, $user, $dest] = $this->tenantWithMember();
        $ticket = TicketType::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $dest->id,
            'name' => 'Tiket Camping',
            'category' => 'Wahana & Atraksi',
            'price' => 50000,
            'stock_qty' => 5,
            'is_available' => true,
            'prep_minutes' => 5,
        ]);

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->call('toggle', $ticket->id);

        $ticket->refresh();
        $this->assertFalse($ticket->is_available);

        // Audit log tercatat
        $this->assertTrue(
            DB::table('audit_logs')
                ->where('entity', 'ticket_type')
                ->where('action', 'toggle_availability')
                ->exists()
        );
    }

    public function test_tampered_tenant_id_for_non_member_is_forbidden(): void
    {
        [$tenantA, $userA] = $this->tenantWithMember();
        $tenantB = Tenant::factory()->create(['status' => 'active']);

        // userA bukan anggota tenantB -> booted() harus abort 403
        Livewire::actingAs($userA)
            ->test('catalog::ticket-manager', ['tenantId' => $tenantB->id])
            ->assertForbidden();
    }

    public function test_invited_tenant_admin_can_manage_tickets_through_livewire_requests(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'active']);
        $operator = User::factory()->create([
            'role' => 'customer',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserTenantRole::create([
            'user_id' => $operator->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        Livewire::actingAs($operator)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->assertOk();
    }
}
