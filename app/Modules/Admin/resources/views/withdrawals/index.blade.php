<x-layouts.admin title="Pencairan Dana">
    @if (session('status'))
        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Pencairan Dana Tenant</h1>
        <p class="text-sm text-zinc-500">Tinjau permintaan, verifikasi rekening, dan catat transfer pencairan dana tenant.</p>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 dark:border-amber-900 dark:bg-amber-950/30">
            <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300">Menunggu Persetujuan</p>
            <p class="mt-2 text-2xl font-bold text-amber-900 dark:text-amber-100">{{ number_format($pendingCount, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-5 dark:border-blue-900 dark:bg-blue-950/30">
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-800 dark:text-blue-300">Disetujui, Menunggu Transfer</p>
            <p class="mt-2 text-2xl font-bold text-blue-900 dark:text-blue-100">{{ number_format($approvedCount, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="mb-4 rounded-xl border border-zinc-200 bg-white p-4 text-sm text-zinc-600 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
        Lakukan transfer melalui kanal bank di luar sistem. Setelah transfer berhasil, tandai pengajuan sebagai sudah dicairkan agar debit masuk ke ledger tenant.
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 p-4 dark:border-zinc-800">
            <form method="GET" action="{{ route('admin.withdrawals.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <label for="status" class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Filter status</label>
                <select id="status" name="status" class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                    <option value="">Semua status</option>
                    <option value="pending" @selected($status === 'pending')>Pending</option>
                    <option value="approved" @selected($status === 'approved')>Approved</option>
                    <option value="disbursed" @selected($status === 'disbursed')>Disbursed</option>
                    <option value="rejected" @selected($status === 'rejected')>Rejected</option>
                </select>
                <button type="submit" class="rounded-lg bg-zinc-800 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-900">Terapkan</button>
                @if ($status)
                    <a href="{{ route('admin.withdrawals.index') }}" class="text-sm text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">Reset</a>
                @endif
            </form>
        </div>

        @if ($withdrawals->isEmpty())
            <div class="p-8">
                <x-empty-state title="Belum Ada Pengajuan" message="Pengajuan pencairan dana tenant akan tampil di sini." />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[72rem] text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/60">
                        <tr>
                            <th class="px-4 py-3">Tenant / Destinasi</th>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3">Rekening Tujuan</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3">Diproses oleh</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($withdrawals as $withdrawal)
                            <tr wire:key="withdrawal-{{ $withdrawal->id }}" class="align-top">
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $withdrawal->tenant->destination?->name ?? $withdrawal->tenant->name }}</p>
                                    <p class="text-xs text-zinc-500">{{ $withdrawal->tenant->name }} · {{ $withdrawal->tenant->code }}</p>
                                </td>
                                <td class="px-4 py-4 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ $withdrawal->created_at?->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                <td class="px-4 py-4 text-right font-bold text-zinc-900 dark:text-zinc-100">
                                    Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}
                                </td>
                                <td class="max-w-xs whitespace-normal px-4 py-4 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ $withdrawal->bank_account_info }}
                                </td>
                                <td class="px-4 py-4 text-center">
                                    <span @class([
                                        'inline-flex rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                        'border-amber-200 bg-amber-50 text-amber-800' => $withdrawal->status === 'pending',
                                        'border-blue-200 bg-blue-50 text-blue-800' => $withdrawal->status === 'approved',
                                        'border-emerald-200 bg-emerald-50 text-emerald-800' => $withdrawal->status === 'disbursed',
                                        'border-red-200 bg-red-50 text-red-800' => $withdrawal->status === 'rejected',
                                    ])>{{ $withdrawal->status }}</span>
                                </td>
                                <td class="px-4 py-4 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ $withdrawal->approvedBy?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-4">
                                    <div class="flex justify-end gap-2">
                                        @if ($withdrawal->status === 'pending')
                                            <form method="POST" action="{{ route('admin.withdrawals.approve', $withdrawal) }}">
                                                @csrf
                                                <button type="submit" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">Setujui</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.withdrawals.reject', $withdrawal) }}">
                                                @csrf
                                                <button type="submit" onclick="return confirm('Tolak pengajuan pencairan ini?')" class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">Tolak</button>
                                            </form>
                                        @elseif ($withdrawal->status === 'approved')
                                            <form method="POST" action="{{ route('admin.withdrawals.disburse', $withdrawal) }}">
                                                @csrf
                                                <button type="submit" onclick="return confirm('Pastikan transfer telah berhasil sebelum menandai pencairan selesai.')" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Tandai dicairkan</button>
                                            </form>
                                        @else
                                            <span class="text-xs text-zinc-400">Tidak ada aksi</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">
                {{ $withdrawals->links() }}
            </div>
        @endif
    </div>
</x-layouts.admin>
