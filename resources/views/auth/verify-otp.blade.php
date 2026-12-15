@extends('layouts.app', ['title' => 'Verifikasi email'])

@section('content')
<main class="grid min-h-screen bg-stone-50 lg:grid-cols-[1fr_1fr]">
    <section class="flex flex-col justify-between bg-navy-950 px-8 py-9 text-white sm:px-14 lg:px-20">
        <x-dompetku-logo href="{{ route('login') }}" image-class="h-11 w-auto sm:h-12" surface class="self-start" />
        <div class="max-w-lg py-16"><p class="mb-4 text-sm font-medium text-emerald-400">Keamanan akun</p><h1 class="text-3xl font-semibold leading-tight sm:text-4xl">Satu langkah untuk masuk.</h1><p class="mt-5 max-w-md leading-7 text-slate-300">Masukkan kode yang dikirim ke emailmu untuk memverifikasi alamat atau menyelesaikan proses masuk.</p></div>
        <p class="text-sm text-slate-400">Jangan bagikan kode verifikasi kepada siapa pun.</p>
    </section>
    <section class="flex items-center justify-center px-6 py-12 sm:px-12"><div class="w-full max-w-md">
        <p class="text-sm font-medium text-emerald-700">Verifikasi email</p><h2 class="mt-2 text-3xl font-bold tracking-tight text-navy-950">Masukkan kode OTP</h2><p class="mt-2 text-sm leading-6 text-slate-500">Kode enam digit berlaku selama lima menit.</p>
        @if (session('status'))<div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
        @if (session('otp_status'))<div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('otp_status') }}</div>@endif
        @if (session('otp_error'))<div role="alert" class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800">{{ session('otp_error') }}</div>@endif
        <livewire:auth.otp-verification />
        @if (! auth()->check() || auth()->user()->hasVerifiedEmail())
            <p class="mt-7 text-center text-sm text-slate-500">Perlu masuk dengan akun lain? <a class="font-bold text-emerald-700 hover:text-emerald-800" href="{{ route('login') }}">Kembali ke login</a></p>
        @endif
        <p class="mt-3 text-center text-sm text-slate-500">Bantuan: <a class="font-bold text-emerald-700 hover:text-emerald-800" href="mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu">halo.dompetku@gmail.com</a></p>
    </div></section>
</main>
@endsection

