<x-layouts.tenant :title="'Gerbang Tiket & QR — ' . $tenant->display_name" :tenant="$tenant">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold text-slate-900 tracking-tight">Gerbang Tiket &amp; Cetak QR</h2>
                <p class="text-sm text-slate-500">Kelola gerbang masuk destinasi wisata Anda serta terbitkan atau cetak kode QR untuk pengunjung.</p>
            </div>
        </div>

        {{-- Form Tambah Gerbang Baru --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
            <h3 class="text-sm font-bold text-slate-900 mb-4">Tambah Gerbang Baru</h3>

            @if ($destinations->isEmpty())
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                    Anda belum memiliki destinasi wisata terdaftar. Lengkapi profil destinasi terlebih dahulu sebelum menambahkan gerbang.
                </div>
            @else
                <form method="POST" action="{{ route('tenant.gerbang-tiket.store', ['tenant' => $tenant->code]) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                    @csrf
                    <div>
                        <label for="destination_id" class="block text-xs font-semibold text-slate-700 mb-1">Destinasi</label>
                        <select id="destination_id" name="destination_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:bg-white focus:outline-none focus:border-blue-600">
                            @foreach ($destinations as $dest)
                                <option value="{{ $dest->id }}" {{ old('destination_id') == $dest->id ? 'selected' : '' }}>{{ $dest->name }}</option>
                            @endforeach
                        </select>
                        @error('destination_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="code" class="block text-xs font-semibold text-slate-700 mb-1">Kode Gerbang</label>
                        <input id="code" type="text" name="code" value="{{ old('code') }}" required maxlength="30" placeholder="GATE-UTAMA"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:bg-white focus:outline-none focus:border-blue-600">
                        @error('code') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="label" class="block text-xs font-semibold text-slate-700 mb-1">Nama Gerbang</label>
                        <input id="label" type="text" name="label" value="{{ old('label') }}" required maxlength="60" placeholder="Gerbang Utama"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:bg-white focus:outline-none focus:border-blue-600">
                        @error('label') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="zone" class="block text-xs font-semibold text-slate-700 mb-1">Zona / Lokasi (Opsional)</label>
                        <input id="zone" type="text" name="zone" value="{{ old('zone') }}" maxlength="60" placeholder="Area Parkir"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:bg-white focus:outline-none focus:border-blue-600">
                        @error('zone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <button type="submit" class="w-full rounded-xl bg-blue-600 hover:bg-blue-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition cursor-pointer">
                            + Tambah Gerbang
                        </button>
                    </div>
                </form>
            @endif
        </div>

        {{-- Daftar Gerbang Milik Tenant --}}
        <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Daftar Gerbang Destinasi Anda</h3>
                <span class="text-xs text-slate-500">Total {{ $gates->count() }} gerbang</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-left text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Destinasi</th>
                            <th class="px-5 py-3.5">Nama Gerbang</th>
                            <th class="px-5 py-3.5">Kode</th>
                            <th class="px-5 py-3.5 text-center">Status Gerbang</th>
                            <th class="px-5 py-3.5 text-center">Status QR</th>
                            <th class="px-5 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($gates as $gate)
                            @php
                                $hasActiveQr = $gate->activeToken && $gate->activeToken->isActive();
                            @endphp
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="px-5 py-4 font-semibold text-slate-900">
                                    {{ $gate->destination->name ?? '-' }}
                                </td>
                                <td class="px-5 py-4">
                                    <span class="font-medium text-slate-800">{{ $gate->label }}</span>
                                    @if ($gate->zone)
                                        <span class="block text-xs text-slate-500">{{ $gate->zone }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 font-mono text-xs text-slate-700">{{ $gate->code }}</td>
                                <td class="px-5 py-4 text-center">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $gate->isActive() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                        {{ $gate->isActive() ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    @if ($hasActiveQr)
                                        <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                                            QR AKTIF
                                        </span>
                                    @else
                                        <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                                            QR TIDAK AKTIF
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <form method="POST" action="{{ route('tenant.gerbang-tiket.rotate', ['tenant' => $tenant->code, 'gate' => $gate->id]) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="rounded-lg bg-blue-600 hover:bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white transition cursor-pointer">
                                                {{ $hasActiveQr ? 'Regenerasi & Cetak QR' : 'Terbitkan & Cetak QR' }}
                                            </button>
                                        </form>

                                        <a href="{{ route('tenant.gerbang-tiket.qr', ['tenant' => $tenant->code, 'gate' => $gate->id]) }}"
                                           class="rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition">
                                            Detail QR
                                        </a>

                                        <form method="POST" action="{{ route('tenant.gerbang-tiket.toggle', ['tenant' => $tenant->code, 'gate' => $gate->id]) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                                                {{ $gate->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada gerbang tiket. Tambahkan gerbang baru melalui formulir di atas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.tenant>
