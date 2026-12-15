<?php

namespace App\Mail;

use App\Enums\EmailOtpPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AuthenticationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public EmailOtpPurpose $purpose,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode verifikasi DompetKu');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.authentication-otp',
            with: [
                'code' => $this->code,
                'purposeDescription' => $this->purpose->description(),
            ],
        );
    }
}
