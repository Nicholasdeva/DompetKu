<?php

use App\Enums\EmailOtpPurpose;
use App\Livewire\Auth\LoginForm;
use App\Livewire\Auth\OtpVerification;
use App\Mail\AuthenticationOtpMail;
use App\Models\EmailOtpChallenge;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('configures a persistent 30-day session with secure cookie defaults', function (): void {
    expect(config('session.lifetime'))->toBe(43200)
        ->and(config('session.expire_on_close'))->toBeFalse()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});

it('registers an unverified account and sends a hashed single-use OTP', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Nadia Putri',
        'email' => 'nadia@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ])->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'nadia@example.test')->firstOrFail();
    $challenge = $user->emailOtpChallenges()->where('purpose', EmailOtpPurpose::Registration->value)->firstOrFail();
    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();

    expect($user->email_verified_at)->toBeNull()
        ->and($user->financialSetting)->not->toBeNull()
        ->and(strlen($mail->code))->toBe(6)
        ->and($challenge->token_hash)->not->toBe($mail->code)
        ->and(Hash::check($mail->code, $challenge->token_hash))->toBeTrue()
        ->and($challenge->expires_at->diffInMinutes(now()))->toBeLessThanOrEqual(5);

    $mail->assertHasTo($user->email);
    expect(config('mail.from.address'))->toBe('halo.dompetku@gmail.com')
        ->and(config('mail.from.name'))->toBe('DompetKu Support');
    expect($mail->render())
        ->toContain($mail->code)
        ->toContain('5 menit')
        ->toContain('Jangan bagikan');
});

it('verifies a registration OTP once and grants access only after verification', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Dina Putri',
        'email' => 'dina@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ])->assertRedirect(route('verification.notice'));

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    $user = User::where('email', 'dina@example.test')->firstOrFail();

    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertDontSee($mail->code);

    Livewire::test(OtpVerification::class)
        ->set('code', $mail->code)
        ->call('verify')
        ->assertRedirect(route('dashboard'))
        ->assertSet('code', '');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($user->emailOtpChallenges()->where('purpose', 'registration')->firstOrFail()->consumed_at)->not->toBeNull();

    expect(app(EmailOtpService::class)->verifyPending($mail->code))->toBeNull();
});

it('rejects incorrect and expired OTP codes without authenticating the user', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Bima Putra',
        'email' => 'bima@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    $user = User::where('email', 'bima@example.test')->firstOrFail();

    Livewire::test(OtpVerification::class)
        ->set('code', '111111')
        ->call('verify')
        ->assertHasErrors('code')
        ->assertSet('code', '')
        ->assertDontSee('111111');

    expect($user->emailOtpChallenges()->firstOrFail()->attempts)->toBe(1)
        ->and($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertGuest();

    $this->travel(6)->minutes();

    Livewire::test(OtpVerification::class)
        ->set('code', $mail->code)
        ->call('verify')
        ->assertHasErrors('code')
        ->assertSet('code', '');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertGuest();
});

it('enforces the resend cooldown and invalidates an older code after resend', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Raka Putra',
        'email' => 'raka@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $oldMail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    $component = Livewire::test(OtpVerification::class)
        ->call('resend')
        ->assertHasErrors('code');

    expect(Mail::sent(AuthenticationOtpMail::class))->toHaveCount(1);

    $this->travelTo(now()->addSeconds(61));

    $component->call('resend')->assertHasNoErrors();
    $newMail = Mail::sent(AuthenticationOtpMail::class)->last();
    $user = User::where('email', 'raka@example.test')->firstOrFail();
    $challenge = $user->emailOtpChallenges()->firstOrFail();

    expect($newMail->code)->not->toBe($oldMail->code)
        ->and(Hash::check($oldMail->code, $challenge->token_hash))->toBeFalse()
        ->and(Hash::check($newMail->code, $challenge->token_hash))->toBeTrue();

    $component->set('code', $oldMail->code)->call('verify')->assertHasErrors('code');
    $component->set('code', $newMail->code)->call('verify')->assertRedirect(route('dashboard'));
});

it('limits OTP verification attempts and resend volume', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Alya Putri',
        'email' => 'alya@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $component = Livewire::test(OtpVerification::class);

    foreach (range(1, 5) as $attempt) {
        $component->set('code', '111111')->call('verify')->assertHasErrors('code');
    }

    $correctCode = Mail::sent(AuthenticationOtpMail::class)->firstOrFail()->code;
    $component->set('code', $correctCode)->call('verify')->assertHasErrors('code');
    expect(User::where('email', 'alya@example.test')->firstOrFail()->fresh()->hasVerifiedEmail())->toBeFalse();

    foreach (range(1, 4) as $resend) {
        $this->travelTo(now()->addSeconds(61));
        $component->call('resend')->assertHasNoErrors();
    }

    $this->travelTo(now()->addSeconds(61));
    $component->call('resend')->assertHasErrors('code');
    expect(Mail::sent(AuthenticationOtpMail::class))->toHaveCount(5);
});

it('shows a safe message when SMTP delivery fails and does not log OTP details', function (): void {
    Log::spy();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Private SMTP response'));

    $this->post(route('register'), [
        'name' => 'Dewi Putri',
        'email' => 'dewi@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ])->assertRedirect(route('verification.notice'));

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('Email kode verifikasi gagal dikirim')
        ->assertDontSee('Private SMTP response');

    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
});

it('prunes only expired OTP challenge records', function (): void {
    $user = User::factory()->create();
    $expired = EmailOtpChallenge::factory()->for($user)->create(['expires_at' => now()->subSecond()]);
    $active = EmailOtpChallenge::factory()->for($user)->create([
        'purpose' => 'email_change',
        'expires_at' => now()->addMinutes(5),
    ]);

    Artisan::call('model:prune', ['--model' => [EmailOtpChallenge::class]]);

    $this->assertDatabaseMissing('email_otp_challenges', ['id' => $expired->id]);
    $this->assertDatabaseHas('email_otp_challenges', ['id' => $active->id]);
});

it('does not send a login OTP for an incorrect password', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'login@example.test', 'password' => 'SecurePass123!']);

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');

    Mail::assertNothingSent();
    $this->assertGuest();
});

it('requires a second OTP step after valid password credentials and rotates the session on success', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'login@example.test', 'password' => 'SecurePass123!']);
    $this->get(route('login'))->assertOk();
    $sessionIdBeforeLogin = session()->getId();

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'SecurePass123!')
        ->call('login')
        ->assertRedirect(route('verification.notice'));

    $sessionIdBeforeOtp = session()->getId();

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    $challenge = $user->emailOtpChallenges()->where('purpose', 'login')->firstOrFail();

    $this->assertGuest();
    expect($mail->purpose)->toBe(EmailOtpPurpose::Login)
        ->and($sessionIdBeforeOtp)->not->toBe($sessionIdBeforeLogin);

    Livewire::test(OtpVerification::class)
        ->set('code', $mail->code)
        ->call('verify')
        ->assertRedirect(route('dashboard'))
        ->assertSet('code', '');

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($sessionIdBeforeOtp);
});

it('limits the remember-me cookie to the configured session lifetime', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'remember@example.test', 'password' => 'SecurePass123!']);

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'SecurePass123!')
        ->set('remember', true)
        ->call('login')
        ->assertRedirect(route('verification.notice'));

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    Livewire::test(OtpVerification::class)
        ->set('code', $mail->code)
        ->call('verify')
        ->assertRedirect(route('dashboard'));

    $recallerCookie = Cookie::queued(Auth::guard('web')->getRecallerName());

    expect($recallerCookie)->not->toBeNull()
        ->and($recallerCookie->getExpiresTime())->toBeGreaterThanOrEqual(now()->addDays(29)->timestamp)
        ->and($recallerCookie->getExpiresTime())->toBeLessThanOrEqual(now()->addDays(30)->timestamp);
});

it('logs out an authenticated user and allows the login page after logout', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    $this->get(route('login'))->assertOk();
});

it('keeps the dashboard inaccessible until the registration OTP is completed', function (): void {
    Mail::fake();

    $this->post(route('register'), [
        'name' => 'Nadia Putri',
        'email' => 'pending@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();
    Livewire::test(OtpVerification::class)
        ->set('code', $mail->code)
        ->call('verify')
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
});

it('does not send an OTP for a valid password on an unverified legacy account', function (): void {
    Mail::fake();
    $user = User::factory()->unverified()->create([
        'email' => 'legacy@example.test',
        'password' => 'SecurePass123!',
    ]);

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'SecurePass123!')
        ->call('login')
        ->assertHasErrors('email');

    Mail::assertNothingSent();
    expect($user->emailOtpChallenges()->exists())->toBeFalse();
    $this->assertGuest();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('Sesi verifikasi tidak ditemukan atau sudah berakhir')
        ->assertDontSee('Kembali ke login');

    $this->followingRedirects()->get(route('login'))
        ->assertOk()
        ->assertSee('Sesi verifikasi tidak ditemukan atau sudah berakhir');
});

it('rate limits invalid login attempts without sending OTP messages', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'limited@example.test', 'password' => 'SecurePass123!']);

    foreach (range(1, 7) as $attempt) {
        Livewire::test(LoginForm::class)
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    Mail::assertNothingSent();
    $this->assertGuest();
});

it('keeps financial routes behind email verification and provides the contact service', function (): void {
    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)->get(route('dashboard'))->assertRedirect(route('verification.notice'));

    $user = User::factory()->create();
    $this->actingAs($user)->get(route('settings', ['section' => 'support']))
        ->assertOk()
        ->assertSee('halo.dompetku@gmail.com')
        ->assertSee('mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu', false)
        ->assertSee('Email belum dikirim sampai kamu menekan tombol kirim');

    $this->post(route('logout'))->assertRedirect(route('login'));
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('mailto:halo.dompetku@gmail.com?subject=Bantuan%20DompetKu', false);
});

it('sends a verification OTP to the new address when a user changes their email', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'old@example.test']);

    $this->actingAs($user)->put(route('settings.profile.update'), [
        'name' => $user->name,
        'email' => 'new@example.test',
    ])->assertRedirect(route('verification.notice'));

    $mail = Mail::sent(AuthenticationOtpMail::class)->firstOrFail();

    expect($mail->purpose)->toBe(EmailOtpPurpose::EmailChange)
        ->and($mail->hasTo('new@example.test'))->toBeTrue();
});
