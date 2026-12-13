<x-layouts.tenant title="Tagihan Platform" :tenant="$tenant">
    <div class="mx-auto max-w-5xl space-y-6">
        <div>
            <h2 class="text-2xl font-bold text-slate-900">Tagihan Komisi Platform</h2>
            <p class="mt-1 text-sm text-slate-600">Komisi dibayar ke platform menggunakan QRIS statis dan diverifikasi oleh Super Admin. Transaksi sebelum fitur tagihan aktif tidak ditagihkan otomatis.</p>
        </div>

        <form method="GET" action="{{ route('tenant.platform-commissions.index', ['tenant' => $tenant->code]) }}" class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-end">
            <div>
                <label for="period" class="mb-1 block text-sm font-medium text-slate-700">Periode tagihan</label>
                <input id="period" name="period" type="month" value="{{ $period->format('Y-m') }}" required
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            </div>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Tampilkan</button>
        </form>

        @if ($summary === null)
            <div class="rounded-xl border border-slate-200 bg-white p-8 text-center">
                <h3 class="font-semibold text-slate-900">Belum ada tagihan untuk periode ini</h3>
                <p class="mt-1 text-sm text-slate-500">Transaksi yang sudah lunas akan tercatat di ringkasan bulanan.</p>
            </div>
        @else
            @php
                $status = (float) $summary->due_commission <= 0
                    ? ($summary->pending_commission_count > 0 && (float) $summary->credit_applied > 0
                        ? 'Ditutup oleh kredit (menunggu pencatatan Super Admin)'
                        : 'Lunas')
                    : ((float) $summary->paid_commission > 0 ? 'Sebagian dibayar' : 'Belum lunas');
            @endphp
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Omzet Kotor</p>
                    <p class="mt-2 text-xl font-bold text-slate-900">Rp {{ number_format($summary->gross_revenue, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-800">Total Komisi</p>
                    <p class="mt-2 text-xl font-bold text-amber-900">Rp {{ number_format($summary->total_commission, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Sudah Dibayar</p>
                    <p class="mt-2 text-xl font-bold text-emerald-900">Rp {{ number_format($summary->paid_commission, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border border-red-200 bg-red-50 p-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-red-800">Sisa Tagihan</p>
                    <p class="mt-2 text-xl font-bold text-red-900">Rp {{ number_format($summary->due_commission, 0, ',', '.') }}</p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm text-slate-700">Status periode <strong>{{ $period->translatedFormat('F Y') }}</strong>: <strong>{{ $status }}</strong>.</p>
                @if ((float) $summary->credit_applied > 0)
                    <p class="mt-2 text-sm text-blue-800">
                        Kredit refund sebesar <strong>Rp {{ number_format($summary->credit_applied, 0, ',', '.') }}</strong>
                        diterapkan pada tagihan periode ini. Sisa kredit tersedia: <strong>Rp {{ number_format($summary->credit_remaining, 0, ',', '.') }}</strong>.
                    </p>
                @endif
                @if ((float) $summary->due_commission > 0)
                    <p class="mt-2 text-sm text-slate-600">Bayar sisa tagihan menggunakan QRIS platform di bawah. Karena QRIS ini statis, masukkan nominal yang tepat saat membayar.</p>
                @else
                    <p class="mt-2 text-sm text-emerald-700">Tagihan periode ini sudah diverifikasi lunas oleh Super Admin.</p>
                @endif
            </div>

            @if ((float) $summary->due_commission > 0)
                <section class="rounded-xl border border-blue-200 bg-white p-5">
                    <h3 class="font-semibold text-slate-900">Pembayaran komisi melalui QRIS platform</h3>
                    <p class="mt-1 text-sm text-slate-600">Masukkan nominal tepat sebesar <strong>Rp {{ number_format($summary->due_commission, 0, ',', '.') }}</strong>.</p>

                    @if ($platformQrisImageUrl)
                        <img src="{{ $platformQrisImageUrl }}" alt="QRIS statis platform untuk pembayaran komisi"
                            class="mx-auto mt-4 max-h-80 max-w-full rounded-xl border border-slate-200 object-contain">
                        <p class="mt-3 text-center text-sm text-slate-600">Simpan bukti pembayaran. Super Admin akan memverifikasi dana yang masuk sebelum menandai tagihan lunas.</p>
                    @else
                        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">QRIS platform belum tersedia. Hubungi Super Admin untuk instruksi pembayaran.</p>
                    @endif
                </section>
            @endif
        @endif
    </div>
</x-layouts.tenant>
