<nav aria-label="Navigasi utama" class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-slate-200 bg-white px-2 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-[0_-6px_24px_rgba(15,23,42,0.05)] lg:hidden">
    @foreach (['dashboard' => 'Beranda', 'transactions' => 'Catat', 'reports' => 'Laporan', 'history' => 'Riwayat', 'settings' => 'Pengaturan'] as $route => $label)
        @php($isActive = request()->routeIs($route, $route . '.*'))
        <a href="{{ route($route) }}" @if ($isActive) aria-current="page" @endif class="flex min-h-14 min-w-0 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl px-1 py-1 text-[10px] font-semibold touch-manipulation {{ $isActive ? 'text-emerald-700' : 'text-slate-500' }}">
            <svg aria-hidden="true" class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                @if ($route === 'dashboard')
                    <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z" />
                @elseif ($route === 'transactions')
                    <circle cx="12" cy="12" r="9" /><path d="M12 8v8M8 12h8" />
                @elseif ($route === 'reports')
                    <path d="M4 19V5M4 19h16" /><path d="m7 15 4-4 3 2 5-6" />
                @elseif ($route === 'history')
                    <circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />
                @else
                    <path d="M4 7h9M17 7h3M4 17h3m5 0h8" /><circle cx="15" cy="7" r="2" /><circle cx="9" cy="17" r="2" />
                @endif
            </svg>
            <span class="max-w-full truncate">{{ $label }}</span>
        </a>
    @endforeach
</nav>
