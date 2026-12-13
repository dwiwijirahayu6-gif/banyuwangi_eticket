@extends('layouts.app')

@section('title', 'Buat Kata Sandi Baru')

@section('content')
<div class="py-12 px-4 flex items-center justify-center bg-slate-100/60 min-h-[calc(100vh-16rem)]">
    <div class="w-full max-w-md p-8 bg-white rounded-2xl shadow-xl border border-slate-200">
        <div class="text-center mb-6">
            <h1 class="text-2xl font-bold text-slate-800">Buat Kata Sandi Baru</h1>
            <p class="text-sm text-slate-500 mt-2">Masukkan kata sandi baru untuk akun Anda.</p>
        </div>

        <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <label for="email" class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email"
                    class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all"
                    placeholder="nama@email.com">
            </div>

            <div>
                <label for="password" class="block text-xs font-semibold text-slate-600 mb-1">Kata sandi baru</label>
                <input id="password" type="password" name="password" required autocomplete="new-password"
                    class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all"
                    placeholder="Masukkan kata sandi baru">
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-semibold text-slate-600 mb-1">Konfirmasi kata sandi</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                    class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all"
                    placeholder="Ulangi kata sandi baru">
            </div>

            <button type="submit"
                class="w-full py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm rounded-xl shadow-md shadow-blue-500/20 transition-all">
                Simpan Kata Sandi Baru
            </button>
        </form>
    </div>
</div>
@endsection
