<x-layouts.tenant :title="'Pengembalian Dana — ' . $tenant->display_name" :tenant="$tenant">
    <div class="space-y-6">
        <div>
            <h2 class="text-xl font-bold tracking-tight text-slate-900">Pengembalian Dana</h2>
            <p class="text-sm text-slate-500">Refund ditransfer manual di luar sistem. Setelah dana dikirim, buka detail reservasi untuk mencatat referensi dan menandai refund selesai.</p>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
            @if ($refundRequests->isEmpty())
                <div class="p-8 text-center">
                    <h3 class="font-semibold text-slate-900">Belum ada permintaan pengembalian dana</h3>
                    <p class="mt-1 text-sm text-slate-500">Pengajuan dari wisatawan akan muncul di sini setelah pesanan berbayar dibatalkan.</p>
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach ($refundRequests as $refundRequest)
                        <article class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-semibold text-slate-900">Pesanan {{ $refundRequest->booking->booking_code }}</h3>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $refundRequest->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                        {{ $refundRequest->status === 'pending' ? 'Menunggu transfer' : 'Refund selesai' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-slate-600">{{ $refundRequest->booking->customer_name }} · {{ $refundRequest->booking->customer_email }}</p>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ $refundRequest->method === 'bank_transfer' ? 'Transfer bank' : 'E-wallet' }} · {{ $refundRequest->provider }}
                                    · Rp {{ number_format((float) $refundRequest->refund_amount, 0, ',', '.') }}
                                </p>
                                @if ($refundRequest->status === 'processed')
                                    <p class="mt-1 text-xs text-slate-500">
                                        Diproses {{ $refundRequest->processed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB
                                        · Referensi {{ $refundRequest->transfer_reference ?: '-' }}
                                    </p>
                                @endif
                            </div>

                            <a href="{{ route('tenant.reservasi.show', ['tenant' => $tenant->code, 'booking' => $refundRequest->booking->booking_code]) }}"
                               class="inline-flex shrink-0 items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold transition {{ $refundRequest->status === 'pending' ? 'bg-blue-600 text-white hover:bg-blue-700' : 'border border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                                {{ $refundRequest->status === 'pending' ? 'Lihat & Validasi Refund' : 'Lihat Reservasi' }}
                            </a>
                        </article>
                    @endforeach
                </div>

                <div class="border-t border-slate-100 p-4">
                    {{ $refundRequests->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts.tenant>
