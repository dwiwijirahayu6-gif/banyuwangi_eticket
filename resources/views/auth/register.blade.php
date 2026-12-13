@extends('layouts.app')

@section('title', 'Daftar Akun')

@section('content')
@php
    $activeType = old('account_type', $selectedType ?? 'customer');
@endphp
<div class="min-h-[calc(100vh-16rem)] bg-slate-100/60 px-4 py-12 flex items-center justify-center">
    <div class="mx-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-8 shadow-xl">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold text-slate-800">Daftar Akun bwihealing.id</h1>
            <p class="mt-1 text-xs text-slate-500">Satu alur pendaftaran sukarela untuk wisatawan dan pengajuan akun pengelola destinasi wisata Banyuwangi.</p>
        </div>

        <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
            @csrf

            <div>
                <span class="mb-2 block text-xs font-semibold text-slate-600">Pilih Jenis Pendaftaran</span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="account_type" value="customer" class="peer sr-only"
                            {{ $activeType === 'customer' ? 'checked' : '' }}
                            onchange="toggleTenantNotice(false)">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 transition peer-checked:border-blue-600 peer-checked:bg-blue-50/70 peer-checked:ring-2 peer-checked:ring-blue-600/20">
                            <p class="text-xs font-bold text-slate-800">Wisatawan (Customer)</p>
                            <p class="mt-0.5 text-[11px] text-slate-500">Pesan tiket wisata Banyuwangi secara online.</p>
                        </div>
                    </label>

                    <label class="cursor-pointer">
                        <input type="radio" name="account_type" value="tenant" class="peer sr-only"
                            {{ $activeType === 'tenant' ? 'checked' : '' }}
                            onchange="toggleTenantNotice(true)">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 transition peer-checked:border-blue-600 peer-checked:bg-blue-50/70 peer-checked:ring-2 peer-checked:ring-blue-600/20">
                            <p class="text-xs font-bold text-slate-800">Daftar Pengelola Wisata</p>
                            <p class="mt-0.5 text-[11px] text-slate-500">Ajukan akun pengelola destinasi wisata.</p>
                        </div>
                    </label>
                </div>
                @error('account_type') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div id="tenant-notice" class="{{ $activeType === 'tenant' ? '' : 'hidden' }} rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-800">
                Akun pengelola destinasi berstatus menunggu aktivasi Super Admin. Setelah mendaftar, lengkapi profil destinasi dan tarif tiket Anda terlebih dahulu.
            </div>

            <div>
                <label for="name" class="mb-1 block text-xs font-semibold text-slate-600">Nama Lengkap / Pengelola</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Nama lengkap Anda" autocomplete="name">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="mb-1 block text-xs font-semibold text-slate-600">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="nama@email.com" autocomplete="email">
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="mb-1 block text-xs font-semibold text-slate-600">Kata Sandi</label>
                <input id="password" type="password" name="password" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Minimal 8 karakter" autocomplete="new-password">
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmation" class="mb-1 block text-xs font-semibold text-slate-600">Konfirmasi Kata Sandi</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Ulangi kata sandi" autocomplete="new-password">
            </div>

            <button type="submit"
                class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-500/20 transition hover:bg-blue-700">
                Daftar Sekarang
            </button>
        </form>

        <p class="mt-6 text-center text-xs text-slate-500">
            Sudah memiliki akun?
            <a href="{{ route('login') }}" class="font-semibold text-blue-600 hover:underline">Masuk di sini</a>
        </p>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleTenantNotice(isTenant) {
        var el = document.getElementById('tenant-notice');
        if (!el) return;
        if (isTenant) {
            el.classList.remove('hidden');
        } else {
            el.classList.add('hidden');
        }
    }
</script>
@endpush
