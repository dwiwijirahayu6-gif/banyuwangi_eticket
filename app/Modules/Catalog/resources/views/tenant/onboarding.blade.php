<x-layouts.tenant :title="'Setup Destinasi — ' . $tenant->display_name" :tenant="$tenant">
    @php($tenantStatus = $tenant->statusPresentation())

    <div class="mx-auto max-w-4xl space-y-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-blue-600">Langkah awal</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Lengkapi profil destinasi</h1>
            <p class="mt-2 text-sm text-slate-600">Isi informasi destinasi terlebih dahulu. Jenis tiket dan tarif dapat ditambahkan dari menu Manajemen Tiket setelah profil tersimpan.</p>
        </div>

        <div
            role="status"
            @class([
                'rounded-xl border px-4 py-3 text-sm',
                'border-emerald-200 bg-emerald-50 text-emerald-900' => $tenantStatus['tone'] === 'success',
                'border-amber-200 bg-amber-50 text-amber-900' => $tenantStatus['tone'] === 'warning',
                'border-red-200 bg-red-50 text-red-900' => $tenantStatus['tone'] === 'danger',
                'border-slate-200 bg-slate-50 text-slate-800' => $tenantStatus['tone'] === 'neutral',
            ])
        >
            {{ $tenantStatus['notice'] }}
        </div>

        <form method="POST" action="{{ route('tenant.onboarding.store', ['tenant' => $tenant->code]) }}" enctype="multipart/form-data" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
            @csrf

            <section class="space-y-4">
                <h2 class="border-b border-slate-100 pb-2 text-sm font-bold uppercase tracking-wider text-slate-800">Profil Destinasi</h2>

                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">Nama Destinasi <span class="text-red-600">*</span></label>
                    <input id="name" name="name" value="{{ old('name', $destination?->name) }}" required maxlength="255"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="location" class="mb-1.5 block text-sm font-medium text-slate-700">Lokasi / Alamat</label>
                        <input id="location" name="location" value="{{ old('location', $destination?->location) }}" maxlength="255"
                            placeholder="Contoh: Desa Sragi, Kecamatan Songgon"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @error('location') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="operating_hours" class="mb-1.5 block text-sm font-medium text-slate-700">Jam Operasional <span class="text-red-600">*</span></label>
                        <input id="operating_hours" name="operating_hours" value="{{ old('operating_hours', $destination?->operating_hours ?? '08:00 - 16:00 WIB') }}" required maxlength="100"
                            placeholder="08:00 - 16:00 WIB"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                        @error('operating_hours') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="description" class="mb-1.5 block text-sm font-medium text-slate-700">Deskripsi</label>
                    <textarea id="description" name="description" rows="3" maxlength="2000"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('description', $destination?->description) }}</textarea>
                    @error('description') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="facilities" class="mb-1.5 block text-sm font-medium text-slate-700">Fasilitas</label>
                        <textarea id="facilities" name="facilities" rows="3" maxlength="2000"
                            placeholder="Contoh: toilet, mushola, area parkir"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('facilities', $destination?->facilities) }}</textarea>
                        @error('facilities') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="safety_guidelines" class="mb-1.5 block text-sm font-medium text-slate-700">Panduan Keselamatan</label>
                        <textarea id="safety_guidelines" name="safety_guidelines" rows="3" maxlength="2000"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ old('safety_guidelines', $destination?->safety_guidelines) }}</textarea>
                        @error('safety_guidelines') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="image" class="mb-1.5 block text-sm font-medium text-slate-700">Foto Utama Destinasi</label>
                    <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/jpg,image/webp"
                        class="block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100">
                    <p class="mt-1 text-xs text-slate-500">Format JPG, JPEG, PNG, atau WebP. Maksimal 2 MB.</p>
                    @error('image') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </section>

            <div class="flex justify-end border-t border-slate-100 pt-5">
                <button type="submit" class="rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white shadow-sm hover:bg-blue-700">
                    Simpan Profil Destinasi
                </button>
            </div>
        </form>
    </div>
</x-layouts.tenant>
