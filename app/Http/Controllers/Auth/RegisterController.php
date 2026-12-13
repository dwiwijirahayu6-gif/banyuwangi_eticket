<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\UnifiedRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(Request $request): View
    {
        $selectedType = $request->query('type') === 'tenant' ? 'tenant' : 'customer';

        return view('auth.register', [
            'selectedType' => $selectedType,
        ]);
    }

    public function store(Request $request, UnifiedRegistrationService $registration): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['nullable', 'in:customer,tenant'],
            'role' => ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'account_type.in' => 'Jenis akun tidak valid.',
            'role.prohibited' => 'Role akun tidak dapat ditentukan melalui formulir.',
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sesuai.',
        ]);

        $accountType = $validated['account_type'] ?? 'customer';

        if ($accountType === 'tenant') {
            $user = $registration->registerTenant($validated);

            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->route('dashboard')
                ->with('success', 'Pendaftaran pengelola berhasil. Lengkapi profil destinasi dan tiket Anda.');
        }

        $user = $registration->registerCustomer($validated);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')
            ->with('success', 'Pendaftaran berhasil. Selamat datang!');
    }
}
