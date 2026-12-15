@extends('layouts.app', ['title' => ucfirst($section)])

@section('content')
<main class="mx-auto grid min-h-screen max-w-2xl place-items-center px-6 py-16 text-center"><div><a href="{{ route('dashboard') }}" class="text-sm font-semibold text-emerald-700">← Kembali ke dashboard</a><div class="mx-auto mt-8 grid size-16 place-items-center rounded-3xl bg-emerald-50 text-2xl font-bold text-emerald-700">{{ strtoupper(substr($section, 0, 1)) }}</div><p class="mt-6 text-sm font-bold uppercase tracking-[.18em] text-emerald-700">Segera hadir</p><h1 class="mt-2 text-3xl font-extrabold text-navy-950">{{ ucfirst($section) }}</h1><p class="mx-auto mt-3 max-w-md leading-7 text-slate-500">Bagian ini sedang disiapkan. Setelah tersedia, kamu dapat mengelola {{ strtolower($section) }} pribadi dari sini.</p></div></main>
@endsection
