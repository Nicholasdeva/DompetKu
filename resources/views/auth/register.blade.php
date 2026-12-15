@extends('layouts.app', ['title' => 'Buat akun'])

@section('content')
<main class="grid min-h-screen lg:grid-cols-[1fr_1fr]">
    <section class="flex flex-col justify-between bg-navy-950 px-8 py-9 text-white sm:px-14 lg:px-20"><x-dompetku-logo href="{{ route('register') }}" image-class="h-11 w-auto sm:h-12" surface class="self-start" /><div class="max-w-lg py-16"><p class="mb-4 text-sm font-medium text-emerald-400">Mulai dari sini</p><h1 class="text-3xl font-semibold leading-tight sm:text-4xl">Satu tempat untuk mencatat uangmu.</h1><p class="mt-5 max-w-md leading-7 text-slate-300">Simpan pemasukan dan pengeluaran dalam catatan pribadi.</p></div><p class="text-sm text-slate-400">Akun baru dimulai dengan saldo Rp0.</p></section>
    <section class="flex items-center justify-center px-6 py-12 sm:px-12"><div class="w-full max-w-md"><p class="text-sm font-medium text-emerald-700">Buat akun</p><h2 class="mt-2 text-3xl font-bold tracking-tight text-navy-950">Buat akun DompetKu</h2><p class="mt-2 text-sm leading-6 text-slate-500">Isi beberapa detail untuk mulai mencatat.</p>
        <livewire:auth.register-form />
        <p class="mt-7 text-center text-sm text-slate-500">Sudah punya akun? <a class="font-bold text-emerald-700 hover:text-emerald-800" href="{{ route('login') }}">Masuk</a></p><p class="mt-3 text-center text-sm text-slate-500">Butuh bantuan? <a class="font-bold text-emerald-700 hover:text-emerald-800" href="mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu">Hubungi DompetKu Support</a></p>
    </div></section>
</main>
@endsection
