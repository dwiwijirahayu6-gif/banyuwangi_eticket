@extends('layouts.app')

@section('title', 'Lupa Kata Sandi')

@section('content')
<div class="py-12 px-4 flex items-center justify-center bg-slate-100/60 min-h-[calc(100vh-16rem)]">
    <div class="w-full max-w-md p-8 bg-white rounded-2xl shadow-xl border border-slate-200">
        <div class="text-center mb-6">
            <h1 class="text-2xl font-bold text-slate-800">Atur Ulang Kata Sandi</h1>
            <p class="text-sm text-slate-500 mt-2">Masukkan email akun Anda. Jika terdaftar, kami akan mengirimkan tautan reset.</p>
        </div>

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                    class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all"
                    placeholder="nama@email.com">
            </div>

            <button type="submit"
                class="w-full py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-sm rounded-xl shadow-md shadow-blue-500/20 transition-all">
                Kirim Tautan Reset
            </button>
        </form>

        <div class="text-center mt-6 text-xs">
            <a href="{{ route('login') }}" class="text-blue-600 font-semibold hover:underline">Kembali ke halaman masuk</a>
        </div>
    </div>
</div>
@endsection
