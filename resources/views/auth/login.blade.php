@extends('layouts.app', [
    'title' => 'Masuk',
    'seoTitle' => 'DompetKu – Aplikasi Manajemen Keuangan Pribadi',
    'metaDescription' => 'DompetKu membantu Anda mencatat pemasukan, pengeluaran, dan memantau kondisi keuangan pribadi dengan mudah.',
    'canonicalUrl' => route('login'),
])

@section('content')
<main class="grid min-h-screen lg:grid-cols-[1fr_1fr]">
    <section class="flex flex-col justify-between bg-navy-950 px-8 py-9 text-white sm:px-14 lg:px-20">
        <x-dompetku-logo href="{{ route('login') }}" image-class="h-11 w-auto sm:h-12" surface class="self-start" />
        <div class="max-w-lg py-16"><p class="mb-4 text-sm font-medium text-emerald-400">Catatan keuangan yang jelas</p><h1 class="text-3xl font-semibold leading-tight sm:text-4xl">Tahu ke mana uangmu pergi.</h1><p class="mt-5 max-w-md leading-7 text-slate-300">Catat pemasukan dan pengeluaran, lalu tinjau kembali kapan saja.</p></div>
        <p class="text-sm text-slate-400">Privat untukmu. Tercatat dengan rapi.</p>
    </section>
    <section class="flex items-center justify-center px-6 py-12 sm:px-12"><div class="w-full max-w-md">
        <p class="text-sm font-medium text-emerald-700">Selamat datang kembali</p><h2 class="mt-2 text-3xl font-bold tracking-tight text-navy-950">Masuk ke akunmu</h2><p class="mt-2 text-sm leading-6 text-slate-500">Masuk untuk melihat saldo dan catatan keuanganmu.</p>
        @if (session('status'))<div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
        <livewire:auth.login-form />
        <p class="mt-7 text-center text-sm text-slate-500">Belum punya akun? <a class="font-bold text-emerald-700 hover:text-emerald-800" href="{{ route('register') }}">Buat akun</a></p>
        <p class="mt-3 text-center text-sm text-slate-500">Butuh bantuan? <a class="font-bold text-emerald-700 hover:text-emerald-800" href="mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu">Hubungi DompetKu Support</a></p>
        <p class="mt-10 text-center text-xs text-slate-400">Developed by Nicholas Deva Yaman</p>
    </div></section>
</main>
@endsection
