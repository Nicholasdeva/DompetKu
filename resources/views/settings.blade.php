@extends('layouts.app', ['title' => 'Pengaturan'])

@section('content')
<div class="min-h-screen bg-stone-50">
    <header class="border-b border-slate-200 bg-white px-4 py-4 sm:px-8"><div class="mx-auto flex max-w-6xl items-center justify-between gap-3"><x-dompetku-logo href="{{ route('dashboard') }}" image-class="h-7 w-auto" /><div class="flex items-center gap-3"><a href="{{ route('dashboard') }}" class="text-sm font-bold text-emerald-700"><span class="hidden sm:inline">← Kembali ke </span>dashboard</a><span class="hidden text-sm font-semibold text-slate-600 sm:inline">{{ $user->name }}</span></div></div></header>
    <main class="mx-auto max-w-6xl px-4 py-8 pb-28 sm:px-8 sm:py-10 sm:pb-28 lg:pb-10">
        <div class="mb-6"><p class="text-sm font-medium text-emerald-700">Pengaturan akun</p><h1 class="mt-1 text-2xl font-bold tracking-tight text-navy-950 sm:text-3xl">{{ $settingsSections[$activeSection]['label'] }}</h1><p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ $settingsSections[$activeSection]['description'] }}</p></div>

        @if (session('status'))<div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif

        <div class="grid items-start gap-5 lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-8">
            <nav aria-label="Kategori pengaturan" class="-mx-4 flex gap-1 overflow-x-auto border-b border-slate-200 px-4 pb-2 sm:-mx-8 sm:px-8 lg:sticky lg:top-4 lg:mx-0 lg:flex-col lg:overflow-visible lg:border-0 lg:px-0 lg:pb-0">
                @foreach ($settingsSections as $id => $section)
                    @php($isActive = $activeSection === $id)
                    <a href="{{ route('settings', ['section' => $id]) }}" @if ($isActive) aria-current="page" @endif class="flex shrink-0 items-center whitespace-nowrap rounded-lg px-3 py-2.5 text-sm font-medium transition-colors {{ $isActive ? 'bg-emerald-50 text-emerald-800 lg:border-l-2 lg:border-emerald-600 lg:font-semibold' : 'text-slate-600 hover:bg-stone-100 hover:text-navy-950' }}">{{ $section['label'] }}</a>
                @endforeach
            </nav>

            <div class="min-w-0">
                @if ($activeSection === 'categories')
                    <livewire:categories.category-manager embedded />
                @endif

                @if ($activeSection === 'profile')
                <section class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <form method="POST" action="{{ route('settings.profile.update', ['section' => 'profile']) }}" x-data="{ submitting: false }" x-on:submit="submitting = true" class="space-y-4">@csrf @method('PUT')
                        <label class="block text-sm font-semibold text-slate-700">Nama<input name="name" type="text" maxlength="255" required autocomplete="name" value="{{ old('name', $user->name) }}" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('name')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <label class="block text-sm font-semibold text-slate-700">Alamat email<input name="email" type="email" maxlength="255" required autocomplete="email" value="{{ old('email', $user->email) }}" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('email')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <p class="text-xs leading-5 text-slate-500">Jika alamat email diubah, kamu perlu memverifikasi alamat baru sebelum melanjutkan menggunakan DompetKu.</p>
                        <button type="submit" x-bind:disabled="submitting" class="rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800 disabled:opacity-60"><span x-show="!submitting">Simpan profil</span><span x-show="submitting" x-cloak>Menyimpan…</span></button>
                    </form>
                </section>
                @endif

                @if ($activeSection === 'security')
                <section class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <p class="mb-5 text-sm leading-6 text-slate-600">Setelah kata sandi diubah, semua sesi akun akan ditutup dan kamu perlu masuk kembali.</p>
                    <form method="POST" action="{{ route('settings.password.update', ['section' => 'security']) }}" x-data="{ submitting: false }" x-on:submit="submitting = true" class="space-y-4">@csrf @method('PUT')
                        <label class="block text-sm font-semibold text-slate-700">Kata sandi saat ini<input name="current_password" type="password" required autocomplete="current-password" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('current_password')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <div class="grid gap-4 sm:grid-cols-2"><label class="block text-sm font-semibold text-slate-700">Kata sandi baru<input name="password" type="password" required autocomplete="new-password" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('password')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label><label class="block text-sm font-semibold text-slate-700">Konfirmasi kata sandi baru<input name="password_confirmation" type="password" required autocomplete="new-password" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"></label></div>
                        <button type="submit" x-bind:disabled="submitting" class="rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800 disabled:opacity-60"><span x-show="!submitting">Ubah kata sandi</span><span x-show="submitting" x-cloak>Memperbarui…</span></button>
                    </form>
                </section>
                @endif

                @if ($activeSection === 'finance')
                <section class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-100 pb-4"><p class="text-sm text-slate-500">Saldo saat ini</p><p class="text-xl font-bold tabular-nums text-navy-950">Rp{{ number_format($currentBalance, 0, ',', '.') }}</p></div>
                    <form method="POST" action="{{ route('settings.update', ['section' => 'finance']) }}" x-data="{ submitting: false }" x-on:submit="submitting = true" class="space-y-4">@csrf @method('PUT')
                        <label class="block text-sm font-semibold text-slate-700">Saldo awal (Rupiah)<input name="opening_balance" type="number" min="0" step="1" required inputmode="numeric" value="{{ old('opening_balance', $setting?->opening_balance ?? 0) }}" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('opening_balance')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <label class="block text-sm font-semibold text-slate-700">Tanggal mulai pencatatan <span class="font-normal text-slate-400">(opsional)</span><input name="opening_balance_date" type="date" value="{{ old('opening_balance_date', $setting?->opening_balance_date?->format('Y-m-d')) }}" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">@error('opening_balance_date')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4"><p class="text-sm text-slate-500">Mata uang <strong class="ml-1 text-slate-700">IDR · Rupiah Indonesia</strong></p><button type="submit" x-bind:disabled="submitting" class="rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800 disabled:opacity-60"><span x-show="!submitting">Simpan pengaturan</span><span x-show="submitting" x-cloak>Menyimpan…</span></button></div>
                    </form>
                </section>
                @endif

                @if ($activeSection === 'preferences')
                <section class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <form method="POST" action="{{ route('settings.preferences.update', ['section' => 'preferences']) }}" x-data="{ submitting: false }" x-on:submit="submitting = true" class="flex flex-col gap-4 sm:flex-row sm:items-end">@csrf @method('PUT')
                        <label class="block flex-1 text-sm font-semibold text-slate-700">Baris riwayat per halaman<select name="history_page_size" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 font-normal outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100"><option value="10" @selected(old('history_page_size', $setting?->history_page_size ?? 10) == 10)>10 transaksi</option><option value="25" @selected(old('history_page_size', $setting?->history_page_size ?? 10) == 25)>25 transaksi</option><option value="50" @selected(old('history_page_size', $setting?->history_page_size ?? 10) == 50)>50 transaksi</option></select>@error('history_page_size')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <button type="submit" x-bind:disabled="submitting" class="rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800 disabled:opacity-60"><span x-show="!submitting">Simpan preferensi</span><span x-show="submitting" x-cloak>Menyimpan…</span></button>
                    </form>
                </section>
                @endif

                @if ($activeSection === 'installation')
                <section data-pwa-installation class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <p data-pwa-install-state role="status" class="mb-5 text-sm leading-6 text-slate-600">DompetKu perlu koneksi internet untuk memuat dan menyimpan data keuangan.</p>
                    <button data-pwa-install-button type="button" class="hidden min-h-11 rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800">Pasang aplikasi</button>
                    <p data-pwa-install-status role="status" aria-live="polite" class="mt-3 hidden text-sm font-semibold text-emerald-700"></p>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="border-t border-slate-100 pt-4 sm:border-t-0 sm:border-l sm:pl-5"><h3 class="text-sm font-semibold text-navy-950">Android / Chrome</h3><p class="mt-1 text-sm leading-6 text-slate-600">Jika tombol pasang muncul, pilih tombol itu. Atau buka menu browser dan pilih <strong>Install app</strong> atau <strong>Add to Home screen</strong>.</p></div>
                        <div class="border-t border-slate-100 pt-4 sm:border-t-0"><h3 class="text-sm font-semibold text-navy-950">iPhone / iPad / Safari</h3><p class="mt-1 text-sm leading-6 text-slate-600">Buka menu <strong>Share</strong>, pilih <strong>Add to Home Screen</strong>, lalu konfirmasi.</p></div>
                    </div>
                </section>
                @endif

                @if ($activeSection === 'account')
                <section class="rounded-2xl border border-rose-200 bg-white p-5 ring-1 ring-rose-100 sm:p-7">
                    <p class="mb-5 text-sm leading-6 text-rose-900">Akun, transaksi, kategori, saldo awal, dan sesi akun ini akan dihapus permanen. Data pengguna lain tidak terpengaruh, dan tindakan ini tidak dapat dibatalkan.</p>
                    <form method="POST" action="{{ route('settings.account.destroy', ['section' => 'account']) }}" x-data="{ submitting: false }" x-on:submit="if (confirm('Hapus akun dan seluruh data keuangan secara permanen?')) { submitting = true } else { $event.preventDefault() }" class="space-y-4">@csrf @method('DELETE')
                        <label class="flex items-start gap-3 rounded-xl border border-rose-100 bg-rose-50/70 p-4 text-sm text-rose-900"><input name="deletion_confirmation" type="checkbox" value="yes" required class="mt-0.5 rounded border-rose-300 text-rose-600 focus:ring-rose-500"><span>Saya memahami bahwa akun dan seluruh data terkait akan dihapus permanen.</span></label>@error('deletion_confirmation')<span class="block text-sm text-rose-600">{{ $message }}</span>@enderror
                        <label class="block text-sm font-semibold text-slate-700">Masukkan kata sandi untuk melanjutkan<input name="current_password" type="password" required autocomplete="current-password" class="mt-1.5 w-full rounded-xl border border-slate-200 px-4 py-3 font-normal outline-none focus:border-rose-500 focus:ring-4 focus:ring-rose-100">@error('current_password')<span class="mt-1 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror</label>
                        <button type="submit" x-bind:disabled="submitting" class="rounded-xl bg-rose-600 px-5 py-3 text-sm font-bold text-white hover:bg-rose-700 disabled:opacity-60"><span x-show="!submitting">Hapus akun permanen</span><span x-show="submitting" x-cloak>Menghapus akun…</span></button>
                    </form>
                </section>
                @endif

                @if ($activeSection === 'support')
                <section class="rounded-2xl bg-white p-5 ring-1 ring-slate-200/80 sm:p-7">
                    <h2 class="text-lg font-semibold text-navy-950">Butuh bantuan?</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Hubungi kami melalui aplikasi email di perangkatmu. Email belum dikirim sampai kamu menekan tombol kirim di aplikasi email.</p>
                    <p class="mt-5 text-sm font-semibold text-slate-700">halo.dompetku@gmail.com</p>
                    <a href="mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu&amp;body=Halo%20tim%20DompetKu%2C%0A%0ASaya%20membutuhkan%20bantuan%20tentang%3A%0A" class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-navy-900 px-5 py-3 text-sm font-bold text-white hover:bg-navy-800">Tulis email bantuan</a>
                </section>
                @endif
            </div>
        </div>
    </main>
    <x-mobile-navigation />
</div>
@endsection
