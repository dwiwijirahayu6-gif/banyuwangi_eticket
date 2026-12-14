<header class="sticky top-0 z-50 border-b border-slate-800 bg-slate-900/90 text-white backdrop-blur-md">
    <div class="mx-auto grid w-full max-w-7xl grid-cols-[1fr_auto] items-center gap-3 px-6 py-4 md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
        <a href="{{ route('home') }}" class="flex items-center gap-1 text-xl font-extrabold tracking-tight">
            <span class="text-white">bwi</span><span class="text-blue-500">healing</span><span class="text-white">.id</span>
        </a>

        <nav class="hidden items-center gap-5 whitespace-nowrap text-xs font-medium md:col-start-2 md:flex lg:gap-8 lg:text-sm">
            <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'font-semibold text-blue-400' : 'text-slate-300 hover:text-white' }} transition">Beranda</a>
            <a href="{{ route('home') }}#katalog" class="text-slate-300 transition hover:text-white">Destinasi Wisata</a>
            <a href="{{ route('tickets.info') }}" class="{{ request()->routeIs('tickets.info') ? 'font-semibold text-blue-400' : 'text-slate-300 hover:text-white' }} transition">Informasi Tiket</a>
            <a href="{{ route('bookings.lookup') }}" class="{{ request()->routeIs('bookings.*') ? 'font-semibold text-blue-400' : 'text-slate-300 hover:text-white' }} transition">Pembatalan Tiket</a>
        </nav>

        <div class="flex items-center justify-self-end gap-3 md:col-start-3">
            @auth
                <span class="hidden max-w-40 truncate text-sm text-white sm:inline">Halo, {{ auth()->user()->name }}</span>
                @if (auth()->user()->role !== 'customer')
                    <a href="{{ route('dashboard') }}" class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-700">
                        Dashboard
                    </a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-full bg-slate-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-slate-600">
                        Keluar
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-700">
                    Login/Daftar
                </a>
            @endauth
        </div>
    </div>
</header>
