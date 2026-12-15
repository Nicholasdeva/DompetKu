<div class="mt-8">
    @if ($pending)
        <p class="mb-5 text-sm text-slate-600">Kode dikirim ke <strong class="text-navy-950">{{ $pending['email'] }}</strong>.</p>
        <form wire:submit="verify" class="space-y-5">
            <label class="block text-sm font-semibold text-slate-700">Kode 6 digit
                <input wire:model="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required aria-describedby="otp-countdown" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-center font-mono text-2xl font-bold tracking-[.45em] outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100">
                @error('code')<span role="alert" class="mt-2 block text-sm font-normal text-rose-600">{{ $message }}</span>@enderror
            </label>
            <p id="otp-countdown" data-otp-countdown data-expires-at="{{ $pending['expires_at'] }}" role="status" aria-live="polite" class="text-sm text-slate-500">Kode berlaku selama 5 menit.</p>
            <button wire:loading.attr="disabled" wire:target="verify" class="w-full rounded-xl bg-navy-900 px-5 py-3.5 font-bold text-white transition hover:bg-navy-800 disabled:opacity-60"><span wire:loading.remove wire:target="verify">Verifikasi dan lanjutkan</span><span wire:loading wire:target="verify">Memeriksa kode…</span></button>
        </form>
        <div class="mt-5 border-t border-slate-100 pt-5">
            <p class="mb-3 text-sm text-slate-500">Tidak menerima email? Periksa folder spam sebelum meminta kode baru.</p>
            <button wire:click="resend" wire:loading.attr="disabled" wire:target="resend" data-otp-resend data-resend-at="{{ $pending['resend_at'] }}" data-label="Kirim ulang kode" disabled class="min-h-10 rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">Kirim ulang kode</button>
            <span wire:loading wire:target="resend" class="ml-2 text-xs text-slate-500">Mengirim…</span>
        </div>
    @elseif (auth()->check() && ! auth()->user()->hasVerifiedEmail())
        <div role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">
            Sesi verifikasi tidak ditemukan atau sudah berakhir. Akunmu tetap terlindungi dan belum dapat mengakses data keuangan. Keluar, lalu hubungi DompetKu Support jika kamu perlu bantuan melanjutkan verifikasi.
        </div>
        <form method="POST" action="{{ route('logout') }}" class="mt-5">
            @csrf
            <button class="w-full rounded-xl bg-navy-900 px-5 py-3.5 font-bold text-white transition hover:bg-navy-800">Keluar</button>
        </form>
    @endif
</div>

