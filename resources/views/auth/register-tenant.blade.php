@extends('layouts.app')

@section('title', 'Daftar sebagai Pengelola Wisata')

@section('content')
<div class="min-h-[calc(100vh-16rem)] bg-slate-100/60 px-4 py-12">
    <div class="mx-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-8 shadow-xl">
        <div class="mb-6 text-center">
            <h1 class="text-2xl font-bold text-slate-800">Daftar Pengelola Wisata</h1>
            <p class="mt-2 text-sm text-slate-500">Buat akun pengelola, lalu lengkapi profil destinasi dan tarif tiket.</p>
        </div>

        <form method="POST" action="{{ route('register.tenant.store') }}" class="space-y-4">
            @csrf

            <div>
                <label for="name" class="mb-1 block text-xs font-semibold text-slate-600">Nama Pengelola</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    autocomplete="name">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="mb-1 block text-xs font-semibold text-slate-600">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    autocomplete="email">
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="mb-1 block text-xs font-semibold text-slate-600">Kata Sandi</label>
                <input id="password" type="password" name="password" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    autocomplete="new-password">
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmation" class="mb-1 block text-xs font-semibold text-slate-600">Konfirmasi Kata Sandi</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-blue-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    autocomplete="new-password">
            </div>

            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-800">
                Akun destinasi berstatus menunggu aktivasi. Setelah mendaftar, lengkapi data wisata dan tarif tiket terlebih dahulu.
            </p>

            <button type="submit"
                class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md transition hover:bg-blue-700">
                Buat Akun Pengelola
            </button>
        </form>

        <p class="mt-6 text-center text-xs text-slate-500">
            Sudah memiliki akun?
            <a href="{{ route('login') }}" class="font-semibold text-blue-600 hover:underline">Masuk di sini</a>
        </p>
    </div>
</div>
@endsection
