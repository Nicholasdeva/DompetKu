<?php

namespace App\Enums;

enum EmailOtpPurpose: string
{
    case Registration = 'registration';
    case Login = 'login';
    case EmailChange = 'email_change';

    public function description(): string
    {
        return match ($this) {
            self::Registration => 'memverifikasi alamat email akun DompetKu',
            self::Login => 'menyelesaikan proses masuk ke akun DompetKu',
            self::EmailChange => 'memverifikasi perubahan alamat email DompetKu',
        };
    }
}
