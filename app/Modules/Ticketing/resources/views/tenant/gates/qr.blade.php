<x-layouts.tenant :title="'QR Gerbang ' . $gate->label . ' — ' . ($gate->destination->name ?? $tenant->display_name)" :tenant="$tenant">
    <div class="max-w-2xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <div>
                <h2 class="text-xl font-bold text-slate-900">QR Gerbang: {{ $gate->label }}</h2>
                <p class="text-xs text-slate-500">Kode Gerbang: <span class="font-mono font-semibold">{{ $gate->code }}</span> &bull; {{ $gate->destination->name ?? $tenant->display_name }}</p>
            </div>
            <a href="{{ route('tenant.gerbang-tiket', ['tenant' => $tenant->code]) }}" class="text-xs font-semibold text-blue-600 hover:underline">
                &larr; Kembali ke Daftar Gerbang
            </a>
        </div>

        @if ($url && $svg)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 print:hidden">
                Token QR baru hanya ditampilkan <strong>satu kali</strong> demi keamanan. Silakan cetak atau unduh file SVG sekarang.
            </div>

            {{-- Kartu QR Siap Cetak --}}
            <div class="mx-auto flex max-w-md flex-col items-center rounded-2xl border-2 border-slate-200 bg-white p-8 text-center text-slate-900 shadow-sm print:border-slate-300 print:shadow-none">
                <div class="inline-flex items-center gap-2 rounded-full bg-blue-50 px-3 py-1 text-xs font-extrabold uppercase tracking-widest text-blue-700 border border-blue-100">
                    Banyuwangi E-Ticket
                </div>

                <h3 class="mt-3 text-lg font-extrabold text-slate-900">
                    {{ $gate->destination->name ?? $tenant->display_name }}
                </h3>

                <p class="mt-1 text-2xl font-black tracking-tight text-blue-700">
                    {{ $gate->label }}
                </p>

                @if ($gate->zone)
                    <p class="text-xs font-medium text-slate-500">{{ $gate->zone }} &bull; Kode: {{ $gate->code }}</p>
                @else
                    <p class="text-xs font-medium text-slate-500">Kode: {{ $gate->code }}</p>
                @endif

                <div class="my-6 rounded-2xl border border-slate-200 bg-white p-4 w-64 [&>svg]:h-auto [&>svg]:w-full">
                    {!! $svg !!}
                </div>

                <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-xs leading-relaxed text-slate-600">
                    <strong class="block text-slate-800 mb-0.5">Petunjuk Penggunaan QR</strong>
                    Pindai kode QR ini dengan kamera smartphone Anda untuk membuka halaman pemesanan tiket resmi {{ $gate->destination->name ?? 'destinasi wisata ini' }}.
                </div>
            </div>

            {{-- Tombol Aksi Unduh & Cetak --}}
            <div class="flex flex-wrap items-center justify-center gap-3 print:hidden">
                <a download="qr-{{ $gate->code }}.svg" href="data:image/svg+xml;base64,{{ base64_encode($svg) }}"
                   class="inline-flex items-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition">
                    Unduh QR (SVG)
                </a>

                <button type="button" onclick="window.print()"
                        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-5 py-2.5 text-xs font-bold text-slate-800 transition cursor-pointer">
                    Cetak QR
                </button>
            </div>
        @else
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Status Token QR Gerbang</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Token QR disimpan dalam bentuk hash terenkripsi dan hanya ditampilkan saat diterbitkan.</p>
                    </div>
                    @if ($gate->activeToken && $gate->activeToken->isActive())
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">QR AKTIF</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">QR TIDAK AKTIF</span>
                    @endif
                </div>

                @if ($gate->activeToken && $gate->activeToken->isActive())
                    <p class="text-xs text-slate-600">
                        Token QR aktif terakhir diterbitkan pada
                        <span class="font-semibold text-slate-800">{{ $gate->activeToken->issued_at?->format('d M Y, H:i') ?? '-' }}</span>.
                        Untuk mencetak ulang atau mengganti QR, lakukan regenerasi QR di bawah ini (token lama otomatis dicabut).
                    </p>
                @else
                    <p class="text-xs text-slate-600">
                        Gerbang ini belum memiliki QR aktif. Klik tombol di bawah ini untuk menerbitkan dan mencetak QR gerbang.
                    </p>
                @endif

                <form method="POST" action="{{ route('tenant.gerbang-tiket.rotate', ['tenant' => $tenant->code, 'gate' => $gate->id]) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-blue-600 hover:bg-blue-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition cursor-pointer">
                        {{ $gate->activeToken ? 'Regenerasi & Tampilkan QR untuk Cetak' : 'Terbitkan & Tampilkan QR untuk Cetak' }}
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.tenant>
