<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class TenantOnboardingController extends Controller
{
    public function edit(Tenant $tenant): RedirectResponse|View
    {
        if ($this->hasDestinationProfile($tenant)) {
            return redirect()->route('tenant.dashboard', ['tenant' => $tenant->code]);
        }

        $destination = $tenant->destinations()->first();

        return view('catalog::tenant.onboarding', [
            'tenant' => $tenant,
            'destination' => $destination,
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($this->hasDestinationProfile($tenant)) {
            return redirect()->route('tenant.dashboard', ['tenant' => $tenant->code]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'operating_hours' => ['required', 'string', 'max:100'],
            'facilities' => ['nullable', 'string', 'max:2000'],
            'safety_guidelines' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'name.required' => 'Nama destinasi wajib diisi.',
            'operating_hours.required' => 'Jam operasional wajib diisi.',
            'image.image' => 'Berkas harus berupa gambar (JPEG, PNG, JPG, atau WebP).',
            'image.max' => 'Ukuran foto utama maksimal 2 MB.',
        ]);

        $newImagePath = null;

        if ($request->hasFile('image')) {
            $newImagePath = $request->file('image')->store('destinations', 'public');

            if ($newImagePath === false) {
                throw new \RuntimeException('Foto destinasi gagal disimpan.');
            }
        }

        $oldImage = null;

        try {
            DB::transaction(function () use ($data, $tenant, $newImagePath, &$oldImage): void {
                $destination = $tenant->destinations()->first();
                $destinationData = [
                    'name' => $data['name'],
                    'slug' => $destination?->slug ?? $this->uniqueSlug($data['name'], $tenant),
                    'location' => $data['location'] ?? null,
                    'description' => $data['description'] ?? null,
                    'operating_hours' => $data['operating_hours'],
                    'facilities' => $data['facilities'] ?? null,
                    'safety_guidelines' => $data['safety_guidelines'] ?? null,
                ];

                if ($newImagePath !== null) {
                    $oldImage = $destination?->image;
                    $destinationData['image'] = 'storage/'.$newImagePath;
                }

                if ($destination === null) {
                    $destination = Destination::create([
                        'tenant_id' => $tenant->id,
                        ...$destinationData,
                    ]);
                } else {
                    $destination->forceFill($destinationData)->save();
                }

                $tenant->forceFill(['name' => $data['name']])->save();
            });
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if (
            $newImagePath !== null
            && $oldImage !== null
            && Str::startsWith($oldImage, 'storage/destinations/')
        ) {
            Storage::disk('public')->delete(Str::after($oldImage, 'storage/'));
        }

        return redirect()->route('tenant.dashboard', ['tenant' => $tenant->code])
            ->with('success', 'Profil destinasi berhasil disimpan. Tambahkan tiket melalui menu Manajemen Tiket.');
    }

    private function hasDestinationProfile(Tenant $tenant): bool
    {
        return $tenant->destinations()->exists();
    }

    private function uniqueSlug(string $name, Tenant $tenant): string
    {
        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            $baseSlug = 'destinasi-'.$tenant->id;
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (Destination::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
