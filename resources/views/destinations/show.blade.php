@extends('layouts.app')

@section('title', $destination->name)

@section('content')
<section class="max-w-5xl mx-auto px-6 py-8">
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-8">

        {{-- Informasi destinasi --}}
        <div class="lg:col-span-2 space-y-4">
            <img src="{{ asset($destination->image) }}" alt="{{ $destination->name }}" class="w-full h-56 object-cover rounded-2xl shadow-sm">
            <h1 class="text-2xl font-extrabold text-slate-900">{{ $destination->name }}</h1>
            <p class="text-sm text-slate-600 leading-relaxed">{{ $destination->description }}</p>
            <dl class="text-sm bg-white border border-slate-200 rounded-xl divide-y divide-slate-100">
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Jam operasional</dt><dd class="font-medium">{{ $destination->operating_hours }}</dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Pengelola</dt><dd class="font-medium text-right">{{ $destination->tenant->name ?? 'Dinas Pariwisata' }}</dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Batas bayar</dt><dd class="font-medium">{{ $paymentWindow }} menit</dd></div>
            </dl>
            <a href="{{ route('tickets.info') }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800">Lihat ketentuan tiket &rarr;</a>
        </div>

        {{-- Form checkout --}}
        <form method="POST" action="{{ route('checkout.store', $destination) }}" id="checkout-form"
              class="lg:col-span-3 bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-6">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900">Pesan Tiket</h2>
                @if ($destination->isTemporarilyClosed())
                    <span class="inline-flex rounded-full bg-rose-100 px-3 py-1 text-xs font-bold text-rose-700">
                        TUTUP SEMENTARA
                    </span>
                @endif
            </div>

            @if ($destination->isTemporarilyClosed())
                <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
                    Maaf, destinasi wisata ini sedang tutup sementara dan belum menerima pemesanan tiket.
                </div>
            @endif

            <div class="space-y-1">
                <label for="visit_date" class="block text-xs font-semibold text-slate-400 uppercase tracking-wider">Tanggal Kunjungan</label>
                <select id="visit_date" name="visit_date" required @disabled($destination->isTemporarilyClosed())
                        class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-blue-500">
                    <option value="">Pilih tanggal kunjungan</option>
                    @foreach ($availableVisitSlots as $slot)
                        <option value="{{ $slot->visit_date->toDateString() }}"
                            @selected(old('visit_date', $availableVisitSlots->first()?->visit_date?->toDateString()) === $slot->visit_date->toDateString())>
                            {{ $slot->visit_date->translatedFormat('l, d F Y') }} — sisa {{ number_format($slot->quota_remaining) }} tiket
                        </option>
                    @endforeach
                </select>
                @if ($availableVisitSlots->isEmpty())
                    <p class="text-xs text-amber-700">Belum ada jadwal aktif dengan kuota tersedia.</p>
                @endif
            </div>

            <div class="space-y-2">
                <span class="block text-xs font-semibold text-slate-400 uppercase tracking-wider">Jenis &amp; Jumlah Tiket (maks. {{ $maxTickets }})</span>
                @forelse ($destination->ticketTypes as $type)
                    <div class="flex items-center justify-between gap-4 border border-slate-200 rounded-xl px-4 py-3">
                        <div>
                            <p class="text-sm font-medium">{{ $type->category }}</p>
                            <p class="text-xs text-slate-500">Rp {{ number_format((float) $type->price, 0, ',', '.') }} / tiket</p>
                        </div>
                        <input type="number" name="quantities[{{ $type->id }}]" min="0" max="{{ $maxTickets }}"
                               @disabled($destination->isTemporarilyClosed() || ! $type->is_available || $type->stock_qty <= 0)
                               value="{{ old('quantities.'.$type->id, 0) }}" data-price="{{ (int) round((float) $type->price) }}"
                               class="qty w-20 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-sm text-center focus:outline-none focus:border-blue-500 disabled:opacity-50">
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Tiket untuk destinasi ini belum tersedia.</p>
                @endforelse
            </div>

            <div class="space-y-4">
                <span class="block text-xs font-semibold text-slate-400 uppercase tracking-wider">Data Pemesan</span>
                <input type="text" name="customer_name" placeholder="Nama lengkap" value="{{ old('customer_name') }}" required maxlength="100" @disabled($destination->isTemporarilyClosed())
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-blue-500 disabled:opacity-60">
                <input type="email" name="customer_email" placeholder="Email (untuk cek &amp; batalkan pesanan)" value="{{ old('customer_email') }}" required @disabled($destination->isTemporarilyClosed())
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-blue-500 disabled:opacity-60">
                <input type="tel" name="customer_phone" placeholder="No. HP, contoh 081234567890" value="{{ old('customer_phone') }}" required @disabled($destination->isTemporarilyClosed())
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-blue-500 disabled:opacity-60">
            </div>

            <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                <div>
                    <p class="text-xs text-slate-500">Total pembayaran</p>
                    <p class="text-xl font-extrabold text-slate-900" id="total">Rp 0</p>
                </div>
                <button type="submit" @disabled($destination->isTemporarilyClosed() || $destination->ticketTypes->isEmpty() || $availableVisitSlots->isEmpty())
                        class="bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold px-6 py-2.5 rounded-xl shadow-md transition">
                    {{ $destination->isTemporarilyClosed() ? 'Tutup Sementara' : 'Lanjut ke Pembayaran' }}
                </button>
            </div>
        </form>
    </div>
</section>
@endsection

@push('scripts')
<script>
    (function () {
        const inputs = document.querySelectorAll('.qty');
        const totalEl = document.getElementById('total');
        function update() {
            let total = 0;
            inputs.forEach(function (input) {
                total += (parseInt(input.value, 10) || 0) * parseInt(input.dataset.price, 10);
            });
            totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
        }
        inputs.forEach(function (input) { input.addEventListener('input', update); });
        update();
    })();
</script>
@endpush