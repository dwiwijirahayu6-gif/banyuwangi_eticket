<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\VisitSlot;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogPublicTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Destination, 1: Tenant} */
    private function destinationWithTenant(string $status = 'active', string $slug = 'kawah-ijen'): array
    {
        $tenant = Tenant::factory()->create(['status' => $status]);
        $destination = Destination::create([
            'tenant_id' => $tenant->id,
            'name' => 'Kawah Ijen',
            'slug' => $slug,
            'operating_hours' => '00:00 - 23:59 WIB',
        ]);

        return [$destination, $tenant];
    }

    private function ticket(Tenant $tenant, Destination $destination, array $attrs = []): TicketType
    {
        return TicketType::create(array_merge([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'name' => 'Tiket Masuk',
            'category' => 'Tiket Masuk',
            'price' => 25000,
            'is_available' => true,
            'stock_qty' => 50,
            'prep_minutes' => 5,
        ], $attrs));
    }

    public function test_catalog_shows_only_active_tenant_and_available_tickets(): void
    {
        [$dest, $tenant] = $this->destinationWithTenant();
        $this->ticket($tenant, $dest, [
            'name' => 'Legacy display name',
            'category' => 'Tiket Masuk',
        ]);
        $this->ticket($tenant, $dest, [
            'name' => 'Legacy sold-out name',
            'category' => 'Tiket Anak',
            'is_available' => false,
        ]);
        $this->ticket($tenant, $dest, [
            'name' => 'Legacy zero-stock name',
            'category' => 'Tiket Terusan',
            'stock_qty' => 0,
        ]);

        // Tenant lain yang tidak aktif tidak boleh muncul
        [$otherDest, $otherTenant] = $this->destinationWithTenant(status: 'suspended', slug: 'wisata-tutup');
        $this->ticket($otherTenant, $otherDest, [
            'name' => 'Legacy suspended name',
            'category' => 'Wahana & Atraksi',
        ]);

        Livewire::test('catalog::ticket-catalog', ['canteenSlug' => $dest->slug])
            ->assertDontSee('Legacy display name')
            ->assertDontSee('Legacy sold-out name')
            ->assertSeeInOrder(['data-sellable="0"', 'Tiket Anak', 'HABIS'], false)
            ->assertSeeInOrder(['data-sellable="1"', 'Tiket Masuk'], false)
            ->assertSeeInOrder(['data-sellable="1"', 'Tiket Terusan'], false)
            ->assertDontSee('Wahana & Atraksi');
    }

    public function test_search_filters_catalog(): void
    {
        [$dest, $tenant] = $this->destinationWithTenant();
        $this->ticket($tenant, $dest, [
            'name' => 'Legacy sunrise name',
            'category' => 'Wahana & Atraksi',
            'description' => 'Sunrise Tour',
        ]);
        $this->ticket($tenant, $dest, [
            'name' => 'Legacy parking name',
            'category' => 'Parkir & Fasilitas',
            'description' => 'Parkir Motor',
            'price' => 20000,
        ]);

        Livewire::test('catalog::ticket-catalog', ['canteenSlug' => $dest->slug])
            ->set('search', 'Sunrise')
            ->assertSee('Wahana & Atraksi')
            ->assertSee('Sunrise Tour')
            ->assertDontSee('Rp 20.000');
    }

    public function test_public_catalog_query_is_free_of_n_plus_one(): void
    {
        [$dest, $tenant] = $this->destinationWithTenant();
        for ($i = 0; $i < 20; $i++) {
            $this->ticket($tenant, $dest, [
                'name' => "Legacy name {$i}",
                'category' => 'Wahana & Atraksi',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $tickets = app(PublicCatalogQuery::class)->browse($dest);
        $tickets->each(function (TicketType $ticket): void {
            // Akses relasi yang di-eager load - tidak boleh memicu query tambahan
            $ticket->tenant->name;
            $ticket->destination->name;
        });

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(6, $count, "Query terlalu banyak ({$count}) — indikasi N+1");
    }

    public function test_customer_landing_page_renders(): void
    {
        [$dest] = $this->destinationWithTenant();
        $this->get(route('customer.home', ['destination' => $dest->slug]))->assertOk();
    }

    public function test_destination_checkout_lists_only_available_tickets_and_open_dates(): void
    {
        [$destination, $tenant] = $this->destinationWithTenant();
        $this->ticket($tenant, $destination, ['category' => 'Tiket Tersedia']);
        $this->ticket($tenant, $destination, [
            'category' => 'Tiket Ditutup',
            'is_available' => false,
        ]);
        $openDate = Carbon::tomorrow('Asia/Jakarta')->toDateString();
        $closedDate = Carbon::tomorrow('Asia/Jakarta')->addDay()->toDateString();

        VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => $openDate,
            'quota_capacity' => 20,
            'quota_remaining' => 8,
            'is_active' => true,
        ]);
        VisitSlot::create([
            'tenant_id' => $tenant->id,
            'destination_id' => $destination->id,
            'visit_date' => $closedDate,
            'quota_capacity' => 20,
            'quota_remaining' => 20,
            'is_active' => false,
        ]);

        $this->get(route('destinations.show', ['destination' => $destination->slug]))
            ->assertOk()
            ->assertSee('Tiket Tersedia')
            ->assertDontSee('Tiket Ditutup')
            ->assertSee($openDate)
            ->assertDontSee($closedDate)
            ->assertSee('sisa 8 tiket');
    }

    public function test_inactive_tenant_destination_page_is_not_public(): void
    {
        [$destination] = $this->destinationWithTenant(status: 'inactive');

        $this->get(route('destinations.show', ['destination' => $destination->slug]))
            ->assertNotFound();
    }
}
