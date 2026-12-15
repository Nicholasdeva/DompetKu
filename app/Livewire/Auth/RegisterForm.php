<?php

namespace App\Livewire\Auth;

use App\Services\EmailOtpService;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class RegisterForm extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function register(EmailOtpService $otp): mixed
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $this->reset(['password', 'password_confirmation']);
        $user = $otp->register($validated);

        if ($user === null) {
            $this->addError('email', 'Batas pembuatan akun tercapai. Coba lagi nanti.');

            return null;
        }

        return $this->redirectRoute('verification.notice');
    }

    public function render(): mixed
    {
        return view('livewire.auth.register-form');
    }
}
