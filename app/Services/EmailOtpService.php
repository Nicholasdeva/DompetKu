<?php

namespace App\Services;

use App\Enums\EmailOtpPurpose;
use App\Mail\AuthenticationOtpMail;
use App\Models\EmailOtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class EmailOtpService
{
    private const SESSION_CHALLENGE_ID = 'auth.otp.challenge_id';

    private const SESSION_PURPOSE = 'auth.otp.purpose';

    private const SESSION_LOGIN_AFTER_VERIFY = 'auth.otp.login_after_verify';

    private const SESSION_REMEMBER = 'auth.otp.remember';

    private const RESEND_COOLDOWN_SECONDS = 60;

    private const MAX_CHALLENGE_ATTEMPTS = 5;

    private const MAX_SENDS_PER_HOUR = 5;

    private const MAX_REGISTRATIONS_PER_HOUR = 5;

    private const MAX_LOGIN_ATTEMPTS_PER_MINUTE = 6;

    private const MAX_VERIFY_ATTEMPTS_PER_MINUTE = 5;

    private static ?string $dummyPasswordHash = null;

    /**
     * @param  array{name: string, email: string, password: string}  $attributes
     */
    public function register(array $attributes): ?User
    {
        $key = $this->registrationKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_REGISTRATIONS_PER_HOUR)) {
            return null;
        }

        RateLimiter::hit($key, 3600);

        $user = DB::transaction(fn (): User => User::create($attributes));
        session()->regenerate();
        $this->issueChallenge($user, EmailOtpPurpose::Registration, true, false);

        return $user;
    }

    public function beginLogin(string $email, string $password, bool $remember): bool
    {
        $loginKey = $this->loginKey($email);

        if (RateLimiter::tooManyAttempts($loginKey, self::MAX_LOGIN_ATTEMPTS_PER_MINUTE)) {
            return false;
        }

        RateLimiter::hit($loginKey, 60);

        $normalizedEmail = Str::lower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();
        $passwordHash = $user?->password ?? (self::$dummyPasswordHash ??= Hash::make(Str::random(40)));

        if (! Hash::check($password, $passwordHash) || $user === null) {
            return false;
        }

        if (! $user->hasVerifiedEmail()) {
            return false;
        }

        session()->regenerate();

        return $this->issueChallenge($user, EmailOtpPurpose::Login, true, $remember);
    }

    public function beginEmailChange(User $user): bool
    {
        session()->regenerate();

        return $this->issueChallenge($user, EmailOtpPurpose::EmailChange, false, false, true);
    }

    /**
     * @return array{email: string, expires_at: int, resend_at: int}|null
     */
    public function pendingContext(): ?array
    {
        $challengeId = session()->get(self::SESSION_CHALLENGE_ID);

        if (! is_numeric($challengeId)) {
            return null;
        }

        $challenge = EmailOtpChallenge::query()->with('user')->find((int) $challengeId);

        if ($challenge === null || $challenge->purpose !== session()->get(self::SESSION_PURPOSE)) {
            return null;
        }

        $email = $challenge->user->email;
        [$localPart, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $maskedLocalPart = mb_substr($localPart, 0, 1).str_repeat('•', max(1, mb_strlen($localPart) - 1));

        return [
            'email' => $maskedLocalPart.'@'.$domain,
            'expires_at' => $challenge->expires_at->timestamp,
            'resend_at' => $challenge->sent_at->addSeconds(self::RESEND_COOLDOWN_SECONDS)->timestamp,
        ];
    }

    /**
     * @return array{user: User, login: bool, remember: bool}|null
     */
    public function verifyPending(string $code): ?array
    {
        $challengeId = session()->get(self::SESSION_CHALLENGE_ID);
        $purpose = session()->get(self::SESSION_PURPOSE);

        if (! is_numeric($challengeId) || ! is_string($purpose)) {
            return null;
        }

        $rateLimitKey = $this->verificationKey((int) $challengeId);

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_VERIFY_ATTEMPTS_PER_MINUTE)) {
            return null;
        }

        RateLimiter::hit($rateLimitKey, 60);

        $result = DB::transaction(function () use ($challengeId, $purpose, $code): ?array {
            $challenge = EmailOtpChallenge::query()
                ->with('user')
                ->whereKey((int) $challengeId)
                ->lockForUpdate()
                ->first();

            if (
                $challenge === null
                || $challenge->purpose !== $purpose
                || $challenge->consumed_at !== null
                || $challenge->expires_at->isPast()
                || $challenge->attempts >= self::MAX_CHALLENGE_ATTEMPTS
            ) {
                return null;
            }

            $challenge->increment('attempts');

            if (! Hash::check($code, $challenge->token_hash)) {
                return null;
            }

            $user = $challenge->user;
            $otpPurpose = EmailOtpPurpose::from($challenge->purpose);

            if ($otpPurpose === EmailOtpPurpose::Login && ! $user->hasVerifiedEmail()) {
                return null;
            }

            if ($otpPurpose !== EmailOtpPurpose::Login) {
                $user->markEmailAsVerified();
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return [
                'user' => $user,
                'login' => (bool) session()->get(self::SESSION_LOGIN_AFTER_VERIFY),
                'remember' => (bool) session()->get(self::SESSION_REMEMBER),
            ];
        });

        if ($result !== null) {
            RateLimiter::clear($rateLimitKey);
        }

        return $result;
    }

    public function resendPending(): bool
    {
        $challengeId = session()->get(self::SESSION_CHALLENGE_ID);
        $purpose = session()->get(self::SESSION_PURPOSE);

        if (! is_numeric($challengeId) || ! is_string($purpose)) {
            return false;
        }

        $challenge = EmailOtpChallenge::query()
            ->whereKey((int) $challengeId)
            ->where('purpose', $purpose)
            ->first();

        if ($challenge === null || $challenge->consumed_at !== null) {
            return false;
        }

        if ($challenge->sent_at->greaterThan(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            return false;
        }

        return $this->issueChallenge(
            $challenge->user()->firstOrFail(),
            EmailOtpPurpose::from($purpose),
            (bool) session()->get(self::SESSION_LOGIN_AFTER_VERIFY),
            (bool) session()->get(self::SESSION_REMEMBER),
            true,
        );
    }

    public function clearPending(): void
    {
        session()->forget([
            self::SESSION_CHALLENGE_ID,
            self::SESSION_PURPOSE,
            self::SESSION_LOGIN_AFTER_VERIFY,
            self::SESSION_REMEMBER,
        ]);
    }

    private function issueChallenge(
        User $user,
        EmailOtpPurpose $purpose,
        bool $loginAfterVerify,
        bool $remember,
        bool $force = false,
    ): bool {
        $challenge = $user->emailOtpChallenges()
            ->where('purpose', $purpose->value)
            ->first();

        if (
            ! $force
            && $challenge !== null
            && $challenge->consumed_at === null
            && $challenge->expires_at->isFuture()
            && $challenge->sent_at->greaterThan(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))
        ) {
            $this->setPending($challenge, $purpose, $loginAfterVerify, $remember);
            session()->flash('otp_status', 'Kode baru saja dikirim. Periksa emailmu dan masukkan kode tersebut.');

            return true;
        }

        $sendKey = $this->sendKey($user, $purpose);

        if (RateLimiter::tooManyAttempts($sendKey, self::MAX_SENDS_PER_HOUR)) {
            session()->flash('otp_error', 'Batas pengiriman kode tercapai. Coba lagi nanti.');

            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        $challenge = DB::transaction(function () use ($user, $purpose, $code, $now): EmailOtpChallenge {
            $challenge = $user->emailOtpChallenges()
                ->where('purpose', $purpose->value)
                ->lockForUpdate()
                ->first() ?? new EmailOtpChallenge([
                    'user_id' => $user->id,
                    'purpose' => $purpose->value,
                ]);

            $challenge->forceFill([
                'token_hash' => Hash::make($code),
                'expires_at' => $now->copy()->addMinutes(5),
                'sent_at' => $now,
                'consumed_at' => null,
                'attempts' => 0,
            ])->save();

            return $challenge;
        });

        $this->setPending($challenge, $purpose, $loginAfterVerify, $remember);
        RateLimiter::hit($sendKey, 3600);

        try {
            Mail::to($user->email)->send(new AuthenticationOtpMail($code, $purpose));
            session()->flash('otp_status', 'Kode verifikasi telah dikirim ke alamat emailmu.');
        } catch (Throwable) {
            session()->flash('otp_error', 'Email kode verifikasi gagal dikirim. Coba minta kode baru setelah satu menit.');
        }

        return true;
    }

    private function setPending(
        EmailOtpChallenge $challenge,
        EmailOtpPurpose $purpose,
        bool $loginAfterVerify,
        bool $remember,
    ): void {
        session()->put([
            self::SESSION_CHALLENGE_ID => $challenge->id,
            self::SESSION_PURPOSE => $purpose->value,
            self::SESSION_LOGIN_AFTER_VERIFY => $loginAfterVerify,
            self::SESSION_REMEMBER => $remember,
        ]);
    }

    private function registrationKey(): string
    {
        return 'otp-registration:'.hash('sha256', (string) request()->ip());
    }

    private function loginKey(string $email): string
    {
        return 'otp-login:'.hash('sha256', Str::lower(trim($email)).'|'.request()->ip());
    }

    private function sendKey(User $user, EmailOtpPurpose $purpose): string
    {
        return 'otp-send:'.$user->id.':'.$purpose->value.':'.hash('sha256', (string) request()->ip());
    }

    private function verificationKey(int $challengeId): string
    {
        return 'otp-verify:'.$challengeId.':'.hash('sha256', (string) request()->ip());
    }
}
