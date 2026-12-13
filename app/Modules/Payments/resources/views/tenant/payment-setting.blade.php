<x-layouts.tenant :title="'Pengaturan QRIS — ' . $tenant->display_name" :tenant="$tenant">
    <div class="space-y-6">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Pengaturan QRIS Pembayaran</h2>
            <p class="text-sm text-slate-500">Kelola QRIS statis milik tenant yang digunakan customer untuk membayar tiket.</p>
        </div>

        <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
            Pembayaran menggunakan QRIS statis milik tenant. Setelah dana diterima, admin tenant mengonfirmasi pembayaran secara manual. Komisi platform dibayar terpisah melalui QRIS platform.
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @php
            $statusClass = match ($setting?->status) {
                'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                'suspended' => 'bg-amber-50 text-amber-700 border-amber-200',
                default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            };
            $statusLabel = match ($setting?->status) {
                'active' => 'Aktif',
                'rejected' => 'Ditolak',
                'suspended' => 'Ditangguhkan',
                default => 'Aktif',
            };
        @endphp

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
            <form method="POST" action="{{ route('tenant.payment-setting.update', ['tenant' => $tenant->code]) }}"
                  enctype="multipart/form-data"
                  class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 lg:col-span-3">
                @csrf
                @method('PUT')

                <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                    <h3 class="text-sm font-bold text-slate-900">QRIS Merchant</h3>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-bold {{ $statusClass }}">
                        {{ $statusLabel }}
                    </span>
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700">Nama Merchant</label>
                    <input name="merchant_name" type="text" maxlength="150"
                           value="{{ old('merchant_name', $setting?->merchant_name ?? 'BANYUWUWANGI E-TICKET') }}"
                           class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    @error('merchant_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700">NMID</label>
                    <input name="nmid" type="text" maxlength="30"
                           value="{{ old('nmid', $setting?->nmid ?? 'ID1026661980718') }}"
                           class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono text-sm">
                    @error('nmid') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700">Foto QRIS</label>
                    <input name="qris_image" type="file" accept="image/jpeg,image/png,image/webp"
                           class="block w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm file:mr-3 file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-bold file:text-blue-700">
                    @error('qris_image') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    <p class="mt-2 text-xs text-slate-500">Unggah foto/hasil scan QRIS merchant. Sistem akan membaca payload QRIS secara otomatis. Maksimal 5 MB.</p>
                </div>

                @if (! $setting?->qris_image_path)
                    <details class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <summary class="cursor-pointer text-xs font-semibold text-slate-700">Opsi cadangan: tempel payload QRIS</summary>
                        <textarea name="qris_payload" minlength="20" maxlength="4096" rows="4"
                                  placeholder="Hanya dipakai jika pembacaan foto QR gagal."
                                  class="mt-3 w-full rounded-lg border border-slate-200 px-3 py-2 font-mono text-xs">{{ old('qris_payload') }}</textarea>
                        @error('qris_payload') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </details>
                @endif

                @if ($setting?->verification_note)
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        <strong>Catatan verifikasi:</strong> {{ $setting->verification_note }}
                    </div>
                @endif

                <button type="submit" class="w-full rounded-xl bg-blue-600 px-5 py-3 text-sm font-bold text-white hover:bg-blue-700">
                    Simpan QRIS
                </button>
            </form>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 lg:col-span-2">
                <h3 class="mb-4 border-b border-slate-100 pb-3 text-sm font-bold text-slate-900">Pratinjau</h3>
                @if ($setting?->qris_image_path)
                    <img src="{{ asset('storage/'.$setting->qris_image_path) }}"
                         alt="QRIS {{ $setting->merchant_name }}"
                         class="mx-auto max-h-72 max-w-full rounded-xl border border-slate-200 object-contain">
                    <p class="mt-3 text-center text-xs text-slate-500">
                        {{ $setting->qris_image_original_name ?? 'Foto QRIS tenant' }}
                    </p>
                @elseif ($setting?->qris_payload)
                    <div id="tenant-qris" class="mx-auto flex justify-center rounded-xl border border-slate-200 p-3"
                         data-payload="{{ $setting->qris_payload }}"></div>
                    <p class="mt-3 text-center text-xs text-slate-500">QRIS aktif/pending milik tenant.</p>
                @else
                    <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center">
                        <p class="text-sm font-semibold text-slate-700">Belum ada QRIS</p>
                        <p class="mt-1 text-xs text-slate-500">QR dari gambar dapat digunakan setelah payload-nya dimasukkan.</p>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($setting?->qris_payload)
        @push('scripts')
            <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
            <script>
                const el = document.getElementById('tenant-qris');
                new QRCode(el, { text: el.dataset.payload, width: 220, height: 220 });
            </script>
        @endpush
    @endif
</x-layouts.tenant>
