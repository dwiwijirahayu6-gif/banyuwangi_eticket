<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Tenant;
use App\Models\TicketType;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class TenantSelfRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_manager_registration_creates_inactive_tenant_owner_and_redirects_to_onboarding(): void
    {
        $this->get(route('register.tenant'))
            ->assertOk()
            ->assertSee('Daftar Pengelola Wisata');

        $response = $this->post(route('register.tenant.store'), [
            'name' => 'Pengelola Ijen',
            'email' => 'pengelola.ijen@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'pengelola.ijen@example.test')->firstOrFail();
        $tenant = Tenant::query()->where('id', $user->tenant_id)->firstOrFail();

        $this->assertSame('tenant_admin', $user->role);
        $this->assertSame('inactive', $tenant->status);
        $this->assertDatabaseHas('user_tenant_roles', [
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role' => 'tenant_admin',
        ]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('tenant.onboarding', ['tenant' => $tenant->code]));

        $this->get(route('tenant.onboarding', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertSee('Lengkapi profil destinasi')
            ->assertSee('Jenis tiket dan tarif dapat ditambahkan dari menu Manajemen Tiket')
            ->assertSee('Tenant Anda masih menunggu aktivasi Super Admin')
            ->assertSee('Menunggu Aktivasi')
            ->assertDontSee('Jenis Tiket dan Tarif')
            ->assertSee('Simpan Profil Destinasi');

        $this->get(route('tenant.destinasi', ['tenant' => $tenant->code]))
            ->assertRedirect(route('tenant.onboarding', ['tenant' => $tenant->code]));

        $this->assertDatabaseCount('destinations', 0);
    }

    public function test_onboarding_status_notice_updates_after_super_admin_activates_tenant(): void
    {
        [$user, $tenant] = $this->registerTenant('pengelola.aktif@example.test');
        $tenant->forceFill(['status' => 'active'])->save();

        $this->actingAs($user)
            ->get(route('tenant.onboarding', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertSee('Aktif')
            ->assertSee('Tenant Anda telah diaktifkan oleh Super Admin')
            ->assertDontSee('Menunggu Aktivasi')
            ->assertDontSee('masih menunggu aktivasi');

        $this->actingAs($user)
            ->post(route('tenant.onboarding.store', ['tenant' => $tenant->code]), [
                'name' => 'Sendang Seruni',
                'operating_hours' => '08:00 - 16:00 WIB',
            ])
            ->assertRedirect(route('tenant.dashboard', ['tenant' => $tenant->code]))
            ->assertSessionHas('success', 'Profil destinasi berhasil disimpan. Tambahkan tiket melalui menu Manajemen Tiket.');
    }

    public function test_tenant_registration_rejects_duplicate_email_with_a_clear_message(): void
    {
        User::factory()->create([
            'email' => 'already-used@example.test',
        ]);

        $this->from(route('register.tenant'))
            ->post(route('register.tenant.store'), [
                'name' => 'Pengelola Baru',
                'email' => 'already-used@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('register.tenant'))
            ->assertSessionHasErrors([
                'email' => 'Email sudah terdaftar.',
            ]);

        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_tenant_registration_rejects_invalid_email_and_password_confirmation(): void
    {
        $this->from(route('register.tenant'))
            ->post(route('register.tenant.store'), [
                'name' => 'Pengelola Baru',
                'email' => 'bukan-email',
                'password' => 'password123',
                'password_confirmation' => 'beda',
            ])
            ->assertSessionHasErrors([
                'email' => 'Format email tidak valid.',
                'password' => 'Konfirmasi kata sandi tidak sesuai.',
            ]);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_tenant_can_complete_destination_onboarding_then_add_ticket_from_ticket_manager(): void
    {
        [$user, $tenant] = $this->registerTenant('pengelola.bangsring@example.test');
        Storage::fake('public');

        $this->actingAs($user)
            ->post(route('tenant.onboarding.store', ['tenant' => $tenant->code]), [
                'name' => 'Pantai Bangsring',
                'location' => 'Bangsring, Wongsorejo',
                'description' => 'Wisata bahari Banyuwangi.',
                'operating_hours' => '08:00 - 17:00 WIB',
                'facilities' => 'Toilet, Mushola, Parkir',
                'safety_guidelines' => 'Ikuti arahan petugas.',
                'image' => UploadedFile::fake()->image('pantai-bangsring.jpg', 800, 600),
            ])
            ->assertRedirect(route('tenant.dashboard', ['tenant' => $tenant->code]))
            ->assertSessionHas('success');

        $tenant->refresh();
        $destination = $tenant->destinations()->firstOrFail();
        $tickets = TicketType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get();

        $this->assertSame('Pantai Bangsring', $tenant->name);
        $this->assertSame('Bangsring, Wongsorejo', $destination->location);
        $this->assertNotNull($destination->image);
        Storage::disk('public')->assertExists(Str::after($destination->image, 'storage/'));
        $this->assertCount(0, $tickets);
        $this->assertSame('inactive', $tenant->status);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('tenant.dashboard', ['tenant' => $tenant->code]));

        Livewire::actingAs($user)
            ->test('catalog::ticket-manager', ['tenantId' => $tenant->id])
            ->assertOk()
            ->set('category', 'Tiket Masuk')
            ->set('basePrice', 25000)
            ->call('createTicket')
            ->assertHasNoErrors();

        $ticket = TicketType::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $this->assertSame('Tiket Masuk', $ticket->name);
        $this->assertSame(25000, (int) $ticket->price);
        $this->assertSame($destination->id, (int) $ticket->destination_id);

        $this->actingAs($user)
            ->get(route('tenant.dashboard', ['tenant' => $tenant->code]))
            ->assertOk()
            ->assertSee('Tenant Anda masih menunggu aktivasi Super Admin')
            ->assertSee('Menunggu Aktivasi');

        $catalog = app(PublicCatalogQuery::class);
        $this->assertCount(0, $catalog->forDestination($destination));

        $tenant->forceFill(['status' => 'active'])->save();

        $this->assertCount(1, $catalog->forDestination($destination));
    }

    public function test_invalid_onboarding_does_not_create_destination_or_ticket(): void
    {
        [$user, $tenant] = $this->registerTenant('pengelola.invalid@example.test');

        $this->actingAs($user)
            ->from(route('tenant.onboarding', ['tenant' => $tenant->code]))
            ->post(route('tenant.onboarding.store', ['tenant' => $tenant->code]), [
                'name' => '',
                'operating_hours' => '',
            ])
            ->assertRedirect(route('tenant.onboarding', ['tenant' => $tenant->code]))
            ->assertSessionHasErrors([
                'name' => 'Nama destinasi wajib diisi.',
                'operating_hours' => 'Jam operasional wajib diisi.',
            ]);

        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_onboarding_transaction_rolls_back_destination_when_tenant_update_fails(): void
    {
        [$user, $tenant] = $this->registerTenant('pengelola.rollback@example.test');
        Storage::fake('public');

        Event::listen('eloquent.updating: '.Tenant::class, static function (): void {
            throw new RuntimeException('Simulated tenant update failure.');
        });

        $this->withoutExceptionHandling();
        $exceptionThrown = false;

        try {
            $this->actingAs($user)->post(
                route('tenant.onboarding.store', ['tenant' => $tenant->code]),
                [
                    'name' => 'Destinasi Gagal',
                    'operating_hours' => '08:00 - 17:00 WIB',
                    'image' => UploadedFile::fake()->image('destinasi-gagal.jpg'),
                ]
            );
        } catch (RuntimeException $exception) {
            $exceptionThrown = $exception->getMessage() === 'Simulated tenant update failure.';
        }

        $this->assertTrue($exceptionThrown, 'The simulated persistence failure should be surfaced.');
        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('ticket_types', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('destinations'));
    }

    public function test_tenant_cannot_view_or_change_another_tenant_onboarding_data(): void
    {
        [$userA] = $this->registerTenant('owner.a@example.test');

        $tenantB = Tenant::factory()->create(['status' => 'inactive']);
        $userB = User::factory()->create([
            'role' => 'tenant_admin',
            'tenant_id' => $tenantB->id,
        ]);
        UserTenantRole::create([
            'user_id' => $userB->id,
            'tenant_id' => $tenantB->id,
            'role' => 'tenant_admin',
        ]);
        $destinationB = Destination::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Destinasi Milik Tenant B',
            'slug' => 'destinasi-milik-tenant-b',
            'operating_hours' => '08:00 - 17:00 WIB',
        ]);

        $this->actingAs($userA)
            ->get(route('tenant.onboarding', ['tenant' => $tenantB->code]))
            ->assertForbidden();

        $this->actingAs($userA)
            ->post(route('tenant.onboarding.store', ['tenant' => $tenantB->code]), [
                'name' => 'Nama yang Tidak Sah',
                'operating_hours' => '24 Jam',
            ])
            ->assertForbidden();

        $this->assertSame('Destinasi Milik Tenant B', $destinationB->refresh()->name);
    }

    public function test_suspended_tenant_is_denied_access_to_onboarding(): void
    {
        [$user, $tenant] = $this->registerTenant('pengelola.suspended@example.test');
        $tenant->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($user)
            ->get(route('tenant.onboarding', ['tenant' => $tenant->code]))
            ->assertForbidden();
    }

    /**
     * @return array{User, Tenant}
     */
    private function registerTenant(string $email): array
    {
        $this->post(route('register.tenant.store'), [
            'name' => 'Pengelola Wisata',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', $email)->firstOrFail();

        return [$user, $user->tenant()->firstOrFail()];
    }
}
