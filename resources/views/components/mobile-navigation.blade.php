<nav aria-label="Navigasi utama" class="fixed inset-x-0 bottom-0 z-10 grid grid-cols-6 border-t border-slate-200 bg-white/95 px-1 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden">
    @foreach (['dashboard' => 'Home', 'transactions' => 'Catat', 'categories' => 'Kategori', 'reports' => 'Laporan', 'history' => 'Riwayat', 'settings' => 'Atur'] as $route => $label)
        @php($isActive = request()->routeIs($route, $route . '.*'))
        <a href="{{ route($route) }}" @if ($isActive) aria-current="page" @endif class="flex min-h-11 flex-col items-center justify-center gap-0.5 py-1 text-[10px] font-semibold touch-manipulation {{ $isActive ? 'text-emerald-700' : 'text-slate-500' }}">
            <span aria-hidden="true" class="text-base leading-4">{{ strtoupper(substr($label, 0, 1)) }}</span>
            <span class="truncate">{{ $label }}</span>
        </a>
    @endforeach
</nav>
