<?php

namespace App\Livewire\Auth;

use App\Services\EmailOtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class OtpVerification extends Component
{
    public string $code = '';

    public function mount(EmailOtpService $otp): mixed
    {
        if ($otp->pendingContext() === null && (! Auth::check() || Auth::user()->hasVerifiedEmail())) {
            return $this->redirectRoute('login');
        }

        return null;
    }

    public function verify(EmailOtpService $otp): mixed
    {
        try {
            $validated = $this->validate([
                'code' => ['required', 'digits:6'],
            ]);
        } catch (ValidationException $exception) {
            $this->reset('code');

            throw $exception;
        }

        $result = $otp->verifyPending($validated['code']);
        $this->reset('code');

        if ($result === null) {
            $this->addError('code', 'Kode tidak valid, kedaluwarsa, atau sudah digunakan.');

            return null;
        }

        $otp->clearPending();
        session()->regenerate();

        if ($result['login']) {
            Auth::guard('web')->setRememberDuration((int) config('session.lifetime'));
            Auth::guard('web')->login($result['user'], $result['remember']);

            return $this->redirectIntended(route('dashboard'));
        }

        if (Auth::id() === $result['user']->id) {
            return $this->redirectRoute('dashboard');
        }

        return $this->redirectRoute('login', navigate: false);
    }

    public function resend(EmailOtpService $otp): void
    {
        $this->resetValidation('code');
        $sent = $otp->resendPending();

        if ($sent) {
            $this->dispatch('otp-resent');
        } elseif (session()->has('otp_error')) {
            $this->addError('code', session()->get('otp_error'));
        } else {
            $this->addError('code', 'Tunggu hingga satu menit berlalu sebelum meminta kode baru.');
        }

        $this->reset('code');
    }

    public function render(EmailOtpService $otp): mixed
    {
        return view('livewire.auth.otp-verification', [
            'pending' => $otp->pendingContext(),
        ]);
    }
}
