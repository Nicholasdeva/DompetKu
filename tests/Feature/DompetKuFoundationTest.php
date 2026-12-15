<?php

use App\Livewire\Auth\LoginForm;
use App\Livewire\Auth\RegisterForm;
use App\Mail\AuthenticationOtpMail;
use App\Models\FinancialSetting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('registers an unverified user, creates private default financial settings, and sends an OTP', function (): void {
    Mail::fake();
    $response = $this->post('/register', [
        'name' => 'Ayu Putri',
        'email' => 'ayu@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ]);

    $user = User::where('email', 'ayu@example.test')->firstOrFail();

    $response->assertRedirect(route('verification.notice'));
    $this->assertGuest();
    $this->assertDatabaseHas('financial_settings', [
        'user_id' => $user->id,
        'opening_balance' => 0,
        'currency' => 'IDR',
    ]);
    expect($user->financialSetting)->toBeInstanceOf(FinancialSetting::class);
    expect($user->password)->not->toBe('SecurePass123!');
    Mail::assertSent(AuthenticationOtpMail::class, fn (AuthenticationOtpMail $mail): bool => $mail->hasTo($user->email));
});

it('validates required registration fields and duplicate email addresses', function (): void {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->from('/register')->post('/register', [
        'name' => '',
        'email' => 'taken@example.test',
        'password' => 'short',
        'password_confirmation' => 'mismatch',
    ])->assertRedirect('/register')->assertSessionHasErrors(['name', 'email', 'password']);
});

it('registers from the Livewire form, creates settings, and waits for email verification', function (): void {
    Mail::fake();
    Livewire::test(RegisterForm::class)
        ->set('name', 'Rani Putri')
        ->set('email', 'rani@example.test')
        ->set('password', 'SecurePass123!')
        ->set('password_confirmation', 'SecurePass123!')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'rani@example.test')->firstOrFail();
    $this->assertGuest();
    $this->assertDatabaseHas('financial_settings', ['user_id' => $user->id, 'currency' => 'IDR']);
});

it('authenticates with valid credentials and rejects an incorrect password', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'login@example.test', 'password' => 'SecurePass123!']);

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');
    $this->assertGuest();

    $this->post('/login', ['email' => $user->email, 'password' => 'SecurePass123!'])
        ->assertRedirect(route('verification.notice'));
    $this->assertGuest();
    Mail::assertSent(AuthenticationOtpMail::class, fn (AuthenticationOtpMail $mail): bool => $mail->hasTo($user->email));
});

it('authenticates through the Livewire login form', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email' => 'livewire@example.test', 'password' => 'SecurePass123!']);

    Livewire::test(LoginForm::class)
        ->set('email', $user->email)
        ->set('password', 'SecurePass123!')
        ->call('login')
        ->assertRedirect(route('verification.notice'));

    $this->assertGuest();
});

it('logs out and invalidates the session', function (): void {
    $this->actingAs(User::factory()->create());

    $this->post('/logout')->assertRedirect(route('login'));

    $this->assertGuest();
});

it('requires authentication for private pages', function (): void {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get('/transactions')->assertRedirect(route('login'));
    $this->get('/settings')->assertRedirect(route('login'));
});

it('keeps each user settings separate and only shows the signed-in users balance', function (): void {
    $firstUser = User::factory()->create(['name' => 'Ayu']);
    $secondUser = User::factory()->create(['name' => 'Bima']);
    $firstUser->financialSetting()->update(['opening_balance' => 150000]);
    $secondUser->financialSetting()->update(['opening_balance' => 990000]);

    $this->actingAs($firstUser)->get('/dashboard')
        ->assertOk()
        ->assertSee('150.000')
        ->assertDontSee('990.000')
        ->assertSee('Belum ada transaksi');

    $this->get(route('settings', ['section' => 'finance']))
        ->assertOk()
        ->assertSee('value="150000"', false)
        ->assertDontSee('990000');

    expect(FinancialSetting::whereBelongsTo($firstUser)->value('opening_balance'))->toBe(150000);
    expect(FinancialSetting::whereBelongsTo($secondUser)->value('opening_balance'))->toBe(990000);
});

it('updates only the signed-in users opening balance', function (): void {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();
    $secondUser->financialSetting()->update(['opening_balance' => 25000]);

    $this->actingAs($firstUser)->put('/settings', [
        'opening_balance' => 75000,
        'opening_balance_date' => '2026-01-01',
    ])->assertRedirect(route('settings', ['section' => 'finance']));

    expect($firstUser->fresh()->financialSetting->opening_balance)->toBe(75000);
    expect($secondUser->fresh()->financialSetting->opening_balance)->toBe(25000);
});
