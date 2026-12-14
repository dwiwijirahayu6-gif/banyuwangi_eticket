<x-layouts.admin title="Komisi/Tagihan Platform">
    @if (session('status'))
        <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Komisi/Tagihan Platform</h1>
        <p class="mt-1 text-sm text-zinc-500">Tinjau omzet dan komisi bulanan tenant. Tandai lunas hanya setelah transfer diterima dan diverifikasi. Transaksi lama tidak ditagihkan otomatis.</p>
    </div>

    <section class="mb-6 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="grid gap-5 md:grid-cols-[1fr_auto] md:items-center">
            <form method="POST" action="{{ route('admin.platform-commissions.qris.store') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <div>
                    <h2 class="font-semibold text-zinc-900 dark:text-zinc-100">QRIS statis platform</h2>
                    <p class="mt-1 text-sm text-zinc-500">Unggah QRIS bisnis milik platform. Tenant akan memindainya dan memasukkan nominal tagihan secara manual.</p>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="min-w-0 flex-1">
                        <label for="qris_image" class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Gambar QRIS (JPG, PNG, atau WebP; maks. 5 MB)</label>
                        <input id="qris_image" name="qris_image" type="file" accept="image/jpeg,image/png,image/webp" required
                            class="block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                        @error('qris_image')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="rounded-lg bg-zinc-800 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-900">Simpan QRIS</button>
                </div>
            </form>

            @if ($platformQrisImageUrl)
                <div class="text-center">
                    <img src="{{ $platformQrisImageUrl }}" alt="QRIS statis platform" class="mx-auto max-h-40 max-w-40 rounded-lg border border-zinc-200 object-contain dark:border-zinc-700">
                    <p class="mt-2 text-xs text-emerald-700 dark:text-emerald-400">QRIS tersedia untuk tenant</p>
                </div>
            @else
                <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">QRIS platform belum diunggah.</p>
            @endif
        </div>
    </section>

    <form method="GET" action="{{ route('admin.platform-commissions.index') }}" class="mb-6 flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:flex-row sm:items-end dark:border-zinc-800 dark:bg-zinc-900">
        <div>
            <label for="period" class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Periode tagihan</label>
            <input id="period" name="period" type="month" value="{{ $period->format('Y-m') }}" required
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
        </div>
        <button type="submit" class="rounded-lg bg-zinc-800 px-4 py-2 text-sm font-semibold text-white hover:bg-zinc-900">Tampilkan</button>
    </form>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-semibold uppercase text-zinc-500">Omzet Kotor</p>
            <p class="mt-2 text-xl font-bold">Rp {{ number_format($grossRevenue, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/30">
            <p class="text-xs font-semibold uppercase text-amber-800 dark:text-amber-300">Total Komisi</p>
            <p class="mt-2 text-xl font-bold text-amber-900 dark:text-amber-100">Rp {{ number_format($commissionTotal, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/30">
            <p class="text-xs font-semibold uppercase text-emerald-800 dark:text-emerald-300">Sudah Dibayar</p>
            <p class="mt-2 text-xl font-bold text-emerald-900 dark:text-emerald-100">Rp {{ number_format($commissionPaid, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
            <p class="text-xs font-semibold uppercase text-red-800 dark:text-red-300">Belum Dibayar</p>
            <p class="mt-2 text-xl font-bold text-red-900 dark:text-red-100">Rp {{ number_format($commissionDue, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        @if ($monthlySummary->isEmpty())
            <div class="p-8">
                <x-empty-state title="Belum Ada Tagihan" message="Belum ada transaksi lunas pada periode ini." />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[76rem] text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/60">
                        <tr>
                            <th class="px-4 py-3">Tenant / Destinasi</th>
                            <th class="px-4 py-3 text-center">Item Tagihan</th>
                            <th class="px-4 py-3 text-right">Omzet Kotor</th>
                            <th class="px-4 py-3 text-right">Total Komisi</th>
                            <th class="px-4 py-3 text-right">Kredit Diterapkan</th>
                            <th class="px-4 py-3 text-right">Sisa Kredit</th>
                            <th class="px-4 py-3 text-right">Sudah Dibayar</th>
                            <th class="px-4 py-3 text-right">Sisa Tagihan</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($monthlySummary as $summary)
                            @php
                                $status = (float) $summary->due_commission <= 0
                                    ? ($summary->pending_commission_count > 0 && (float) $summary->credit_applied > 0
                                        ? 'Menunggu pencatatan kredit'
                                        : 'Lunas')
                                    : ((float) $summary->paid_commission > 0 ? 'Sebagian' : 'Belum lunas');
                            @endphp
                            <tr>
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $summary->tenant->destination?->name ?? $summary->tenant->name }}</p>
                                    <p class="text-xs text-zinc-500">{{ $summary->tenant->name }} · {{ $summary->tenant->code }}</p>
                                </td>
                                <td class="px-4 py-4 text-center">{{ number_format($summary->booking_item_count) }}</td>
                                <td class="px-4 py-4 text-right">Rp {{ number_format($summary->gross_revenue, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right font-semibold">Rp {{ number_format($summary->total_commission, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-blue-700">Rp {{ number_format($summary->credit_applied, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-blue-700">Rp {{ number_format($summary->credit_remaining, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right text-emerald-700">Rp {{ number_format($summary->paid_commission, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-right font-bold text-red-700">Rp {{ number_format($summary->due_commission, 0, ',', '.') }}</td>
                                <td class="px-4 py-4 text-center">{{ $status }}</td>
                                <td class="px-4 py-4 text-right">
                                    @if ($summary->pending_commission_count > 0)
                                        <form method="POST" action="{{ route('admin.platform-commissions.settle', ['tenant' => $summary->tenant, 'period' => $period->format('Y-m')]) }}">
                                            @csrf
                                            <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                                            <button type="submit" onclick="return confirm('{{ (float) $summary->due_commission > 0 ? 'Pastikan transfer komisi tenant ini sudah diterima sebelum menandai lunas.' : 'Pastikan kredit refund diterapkan sebelum menutup tagihan periode ini.' }}')"
                                                class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                                {{ (float) $summary->due_commission > 0 ? 'Tandai lunas' : 'Catat pelunasan kredit' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-zinc-400">Tidak ada aksi</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.admin>
