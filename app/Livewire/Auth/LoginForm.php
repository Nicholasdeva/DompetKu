<?php

namespace App\Livewire\Auth;

use App\Services\EmailOtpService;
use Livewire\Component;

class LoginForm extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(EmailOtpService $otp): mixed
    {
        $credentials = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->reset('password');

        if (! $otp->beginLogin($credentials['email'], $credentials['password'], $this->remember)) {
            $this->addError('email', 'Email atau kata sandi tidak sesuai, atau batas percobaan telah tercapai.');

            return null;
        }

        return $this->redirectRoute('verification.notice');
    }

    public function render(): mixed
    {
        return view('livewire.auth.login-form');
    }
}
