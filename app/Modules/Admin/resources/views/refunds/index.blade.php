<x-layouts.admin title="Pengelolaan Refund">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Pengelolaan Refund</h1>
        <p class="mt-1 text-sm text-zinc-500">Refund pesanan lintas destinasi diproses oleh Super Admin. Tandai selesai hanya setelah transfer benar-benar dilakukan.</p>
    </div>

    @if (session('error'))
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif
    @error('transfer_reference')
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ $message }}
        </div>
    @enderror

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        @if ($refundRequests->isEmpty())
            <div class="p-8 text-center">
                <h2 class="font-semibold text-zinc-900 dark:text-zinc-100">Belum ada permintaan refund</h2>
                <p class="mt-1 text-sm text-zinc-500">Permintaan refund lintas destinasi yang perlu ditangani akan muncul di sini.</p>
            </div>
        @else
            <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($refundRequests as $refundRequest)
                    <article class="space-y-4 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="font-semibold text-zinc-900 dark:text-zinc-100">
                                    Pesanan {{ $refundRequest->booking->booking_code }}
                                </h2>
                                <p class="mt-1 text-sm text-zinc-500">
                                    {{ $refundRequest->booking->customer_name }}
                                    · {{ $refundRequest->tenant?->name ?? 'Pesanan lintas destinasi' }}
                                </p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $refundRequest->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">
                                {{ $refundRequest->status === 'pending' ? 'Menunggu refund' : 'Refund selesai' }}
                            </span>
                        </div>

                        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <dt class="text-zinc-500">Jumlah refund</dt>
                                <dd class="font-semibold text-zinc-900 dark:text-zinc-100">Rp {{ number_format((float) $refundRequest->refund_amount, 0, ',', '.') }}</dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500">Metode</dt>
                                <dd class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $refundRequest->method === 'bank_transfer' ? 'Transfer bank' : 'E-wallet' }} · {{ $refundRequest->provider }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500">Nama penerima</dt>
                                <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ $refundRequest->status === 'pending' ? $refundRequest->account_holder : 'Disembunyikan setelah diproses' }}</dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500">Rekening / akun tujuan</dt>
                                <dd class="font-mono font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $refundRequest->status === 'pending' ? $refundRequest->account_identifier : $refundRequest->maskedAccountIdentifier() }}
                                </dd>
                            </div>
                        </dl>

                        @if ($refundRequest->status === 'pending')
                            <form method="POST" action="{{ route('admin.refunds.process', ['refundRequest' => $refundRequest]) }}"
                                class="flex flex-col gap-3 border-t border-zinc-100 pt-4 sm:flex-row sm:items-end dark:border-zinc-800"
                                onsubmit="return confirm('Pastikan dana refund sudah ditransfer sebelum menyelesaikan permintaan ini.')">
                                @csrf
                                <div class="min-w-0 flex-1">
                                    <label for="transfer_reference_{{ $refundRequest->id }}" class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Referensi transfer</label>
                                    <input id="transfer_reference_{{ $refundRequest->id }}" name="transfer_reference" type="text" maxlength="150" required
                                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                                        placeholder="Nomor referensi / bukti transfer">
                                    @error('transfer_reference')
                                        <span class="mt-1 block text-sm text-red-600">{{ $message }}</span>
                                    @enderror
                                </div>
                                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                                    Tandai refund selesai
                                </button>
                            </form>
                        @else
                            <p class="border-t border-zinc-100 pt-3 text-sm text-zinc-500 dark:border-zinc-800">
                                Referensi transfer: <span class="font-mono font-medium text-zinc-800 dark:text-zinc-200">{{ $refundRequest->transfer_reference ?: '-' }}</span>
                                · Diproses {{ $refundRequest->processed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB
                                oleh {{ $refundRequest->processedBy?->name ?? 'akun yang sudah dihapus' }}.
                            </p>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">
                {{ $refundRequests->links() }}
            </div>
        @endif
    </div>
</x-layouts.admin>
