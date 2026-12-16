<?php

namespace App\Http\Controllers;

use App\Services\BalanceSummaryService;
use App\Services\EmailOtpService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function edit(Request $request, BalanceSummaryService $balanceSummary): View
    {
        $user = $request->user();
        $sections = [
            'categories' => [
                'label' => 'Kategori',
                'description' => 'Kelola kategori pemasukan dan pengeluaranmu.',
            ],
            'profile' => [
                'label' => 'Profil',
                'description' => 'Perbarui nama dan alamat email akunmu.',
            ],
            'security' => [
                'label' => 'Keamanan',
                'description' => 'Ubah kata sandi untuk menjaga akses akunmu.',
            ],
            'finance' => [
                'label' => 'Pengaturan keuangan',
                'description' => 'Saldo awal menjadi dasar perhitungan saldo. Transaksi sebelum tanggal mulai pencatatan tidak ikut dihitung.',
            ],
            'preferences' => [
                'label' => 'Preferensi aplikasi',
                'description' => 'Atur jumlah transaksi yang ditampilkan di setiap halaman riwayat.',
            ],
            'installation' => [
                'label' => 'Instalasi aplikasi',
                'description' => 'Tambahkan DompetKu ke layar utama untuk akses yang lebih cepat.',
            ],
            'account' => [
                'label' => 'Hapus akun',
                'description' => 'Penghapusan akun akan menghapus seluruh data secara permanen.',
            ],
            'support' => [
                'label' => 'Hubungi dukungan',
                'description' => 'Hubungi tim DompetKu jika kamu membutuhkan bantuan.',
            ],
        ];
        $requestedSection = $request->query('section', 'profile');
        $activeSection = is_string($requestedSection) && array_key_exists($requestedSection, $sections)
            ? $requestedSection
            : 'profile';

        return view('settings', [
            'user' => $user,
            'setting' => $user->financialSetting,
            'currentBalance' => $balanceSummary->summarize($user)['balance'],
            'settingsSections' => $sections,
            'activeSection' => $activeSection,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'opening_balance' => ['required', 'integer', 'min:0'],
            'opening_balance_date' => ['nullable', 'date'],
        ]);

        $request->user()->financialSetting()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $validated,
        );

        return redirect()->route('settings', ['section' => 'finance'])->with('status', 'Pengaturan saldo awal berhasil disimpan.');
    }

    public function updateProfile(Request $request, EmailOtpService $otp): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
        ]);
        $emailChanged = $user->email !== $validated['email'];
        $user->fill($validated);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $otp->beginEmailChange($user);

            return redirect()->route('verification.notice')->with('status', 'Masukkan kode untuk memverifikasi alamat email yang baru.');
        }

        return redirect()->route('settings', ['section' => 'profile'])->with('status', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except(['current_password', 'password', 'password_confirmation']));
        }

        $user = $request->user();
        $user->update(['password' => $validator->validated()['password']]);
        $this->forgetDatabaseSessions($user->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Kata sandi berhasil diperbarui. Silakan masuk kembali.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'history_page_size' => ['required', 'integer', Rule::in([10, 25, 50])],
        ]);

        $request->user()->financialSetting()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['history_page_size' => (int) $validated['history_page_size']],
        );

        return redirect()->route('settings', ['section' => 'preferences'])->with('status', 'Preferensi tampilan berhasil disimpan.');
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => ['required', 'current_password'],
            'deletion_confirmation' => ['accepted'],
        ], [
            'current_password.current_password' => 'Kata sandi tidak sesuai.',
            'deletion_confirmation.accepted' => 'Konfirmasi penghapusan akun wajib dicentang.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except(['current_password']));
        }

        $user = $request->user();
        $userId = $user->id;
        $email = $user->email;

        Auth::guard('web')->logout();
        DB::transaction(function () use ($user, $userId, $email): void {
            $this->forgetDatabaseSessions($userId);
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            $user->delete();
        });
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Akun dan seluruh data terkait telah dihapus.');
    }

    private function forgetDatabaseSessions(int $userId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId)
            ->delete();
    }
}
