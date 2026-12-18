@extends('layouts.app', ['title' => 'Dashboard'])

@section('content')
<div class="min-h-screen">
    <aside class="fixed inset-y-0 left-0 z-20 hidden h-screen min-h-screen w-[250px] overflow-y-auto overscroll-contain border-r border-slate-200 bg-white px-5 py-7 lg:flex lg:flex-col">
        <x-dompetku-logo href="{{ route('dashboard') }}" image-class="h-8 w-auto" class="justify-start px-3" />
        <p class="mb-3 mt-12 px-3 text-[11px] font-bold uppercase tracking-[.18em] text-slate-400">Menu utama</p>
        <nav aria-label="Menu utama" class="space-y-1">@foreach (['dashboard' => 'Dashboard', 'transactions' => 'Transaksi', 'categories' => 'Kategori', 'reports' => 'Laporan', 'history' => 'Riwayat', 'settings' => 'Pengaturan'] as $route => $label)<a href="{{ route($route) }}" @if (request()->routeIs($route, $route.'.*')) aria-current="page" @endif class="flex cursor-pointer items-center rounded-xl px-3 py-3 text-sm font-semibold {{ request()->routeIs($route, $route.'.*') ? 'bg-emerald-50 text-emerald-800' : 'text-slate-600 hover:bg-slate-50' }}">{{ $label }}</a>@endforeach</nav>
    </aside>
    <main class="min-w-0 lg:ml-[250px]">
        <header class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4 sm:px-8"><x-dompetku-logo href="{{ route('dashboard') }}" image-class="h-7 w-auto" class="lg:hidden" /><div class="hidden text-sm text-slate-500 lg:block">Ringkasan keuangan</div><div class="flex items-center gap-3"><span class="hidden text-sm font-semibold text-slate-600 sm:block">{{ $user->name }}</span><div class="grid size-9 place-items-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">{{ strtoupper(substr($user->name, 0, 1)) }}</div><form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm font-semibold text-slate-500 hover:text-navy-900">Keluar</button></form></div></header>
        <div class="pb-24 lg:pb-8"><livewire:dashboard-analytics /></div>
        <x-mobile-navigation />
    </main>
</div>
@endsection
