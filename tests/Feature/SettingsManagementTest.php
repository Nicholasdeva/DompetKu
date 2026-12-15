<?php

use App\Livewire\History\TransactionHistory;
use App\Mail\AuthenticationOtpMail;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceSummaryService;
use App\Services\DashboardAnalyticsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('shows the signed-in users profile and links to each settings section', function (): void {
    $user = User::factory()->create(['name' => 'Dina Pengguna', 'email' => 'dina@example.test']);
    $other = User::factory()->create(['name' => 'Data Pengguna Lain', 'email' => 'lain@example.test']);

    $this->actingAs($user)->get(route('settings'))
        ->assertOk()
        ->assertSee('Dina Pengguna')
        ->assertSee('dina@example.test')
        ->assertSee('Profil')
        ->assertSee('Keamanan')
        ->assertSee('Pengaturan keuangan')
        ->assertSee('Preferensi aplikasi')
        ->assertSee('Hapus akun')
        ->assertSee('section=installation')
        ->assertSee('name="email"', false)
        ->assertDontSee('name="current_password"', false)
        ->assertDontSee('Data Pengguna Lain');

    $this->get(route('settings', ['section' => 'finance']))
        ->assertOk()
        ->assertSee('IDR · Rupiah Indonesia');
});

it('updates only the signed-in users profile and clears verification when the email changes', function (): void {
    Mail::fake();
    $user = User::factory()->create(['email_verified_at' => '2026-01-10 10:00:00']);
    $other = User::factory()->create(['name' => 'Akun Tetap']);

    $this->actingAs($user)->put(route('settings.profile.update'), [
        'name' => 'Nama Baru',
        'email' => 'baru@example.test',
        'user_id' => $other->id,
    ])->assertRedirect(route('verification.notice'));

    expect($user->fresh()->name)->toBe('Nama Baru')
        ->and($user->fresh()->email)->toBe('baru@example.test')
        ->and($user->fresh()->email_verified_at)->toBeNull()
        ->and($other->fresh()->name)->toBe('Akun Tetap');

    Mail::assertSent(AuthenticationOtpMail::class, fn (AuthenticationOtpMail $mail): bool => $mail->hasTo('baru@example.test'));
});

it('keeps the current verification state when the email address does not change', function (): void {
    $verifiedAt = '2026-02-14 09:30:00';
    $user = User::factory()->create(['email' => 'tetap@example.test', 'email_verified_at' => $verifiedAt]);

    $this->actingAs($user)->put(route('settings.profile.update'), [
        'name' => 'Nama Diperbarui',
        'email' => 'tetap@example.test',
    ])->assertRedirect(route('settings', ['section' => 'profile']));

    expect($user->fresh()->email_verified_at?->toDateTimeString())->toBe($verifiedAt);
});

it('rejects duplicate and invalid profile email addresses', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create(['email' => 'terpakai@example.test']);

    $this->actingAs($user)->put(route('settings.profile.update'), [
        'name' => 'Nama',
        'email' => $other->email,
    ])->assertSessionHasErrors('email');

    $this->put(route('settings.profile.update'), [
        'name' => 'Nama',
        'email' => 'Bukan-email',
    ])->assertSessionHasErrors('email');

    expect($user->fresh()->email)->not->toBe($other->email);
});

it('requires the current password and matching confirmation before changing the password', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->put(route('settings.password.update'), [
        'current_password' => 'wrong-password',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertSessionHasErrors('current_password');

    $this->put(route('settings.password.update'), [
        'current_password' => 'password',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'DifferentPassword123!',
    ])->assertSessionHasErrors('password');

    $oldInput = session()->get('_old_input', []);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and($oldInput)->not->toHaveKey('current_password')
        ->and($oldInput)->not->toHaveKey('password')
        ->and($oldInput)->not->toHaveKey('password_confirmation');
});

it('hashes a new password and invalidates the users database sessions', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'settings-user-session', 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
        ['id' => 'other-user-session', 'user_id' => $other->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->actingAs($user)->put(route('settings.password.update'), [
        'current_password' => 'password',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertRedirect(route('login'))->assertSessionHas('status');

    $this->assertGuest();
    $this->get(route('login'))->assertOk()->assertSee('Kata sandi berhasil diperbarui. Silakan masuk kembali.');
    expect(Hash::check('NewPassword123!', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->password)->not->toBe('NewPassword123!');
    $this->assertDatabaseMissing('sessions', ['id' => 'settings-user-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'other-user-session', 'user_id' => $other->id]);
});

it('updates the opening balance without creating transactions and recalculates the dashboard balance', function (): void {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $other = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 25000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 5000, 'transaction_date' => '2026-12-11']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 90000, 'transaction_date' => '2026-12-09']);
    $transactionCount = $user->transactions()->count();

    $this->actingAs($user)->put(route('settings.update'), [
        'opening_balance' => 100000,
        'opening_balance_date' => '2026-12-10',
        'user_id' => $other->id,
    ])->assertRedirect(route('settings', ['section' => 'finance']));

    expect(app(BalanceSummaryService::class)->summarize($user->fresh())['balance'])->toBe(120000)
        ->and(app(DashboardAnalyticsService::class)->build($user->fresh(), 'month')['summary']['balance'])->toBe(120000)
        ->and($user->transactions()->count())->toBe($transactionCount)
        ->and($other->fresh()->financialSetting->opening_balance)->toBe(0);

    $this->get(route('dashboard'))->assertOk()->assertSee('Rp120.000');
});

it('applies the opening date inclusively to balance calculations', function (): void {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 40000, 'transaction_date' => '2026-12-09']);
    Transaction::factory()->for($user)->create(['type' => 'income', 'amount' => 30000, 'transaction_date' => '2026-12-10']);
    Transaction::factory()->for($user)->create(['type' => 'expense', 'amount' => 7000, 'transaction_date' => '2026-12-11']);

    $this->actingAs($user)->put(route('settings.update'), [
        'opening_balance' => 50000,
        'opening_balance_date' => '2026-12-10',
    ])->assertRedirect(route('settings', ['section' => 'finance']));

    expect(app(BalanceSummaryService::class)->summarize($user->fresh())['balance'])->toBe(73000);
});

it('rejects invalid opening balances and dates without changing financial settings', function (): void {
    $user = User::factory()->create();
    $user->financialSetting()->update(['opening_balance' => 45000, 'opening_balance_date' => '2026-12-01']);

    $this->actingAs($user)->put(route('settings.update'), [
        'opening_balance' => '-1',
        'opening_balance_date' => 'not-a-date',
    ])->assertSessionHasErrors(['opening_balance', 'opening_balance_date']);

    expect($user->fresh()->financialSetting->opening_balance)->toBe(45000)
        ->and($user->fresh()->financialSetting->opening_balance_date->toDateString())->toBe('2026-12-01');
});

it('saves the history page-size preference per user and applies it to the history page', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->put(route('settings.preferences.update'), ['history_page_size' => 25])
        ->assertRedirect(route('settings', ['section' => 'preferences']));

    expect($user->fresh()->financialSetting->history_page_size)->toBe(25)
        ->and($other->fresh()->financialSetting->history_page_size)->toBe(10);

    Livewire::actingAs($user)->test(TransactionHistory::class)
        ->assertSet('perPage', '25')
        ->assertSet('appliedFilters.perPage', 25);
});

it('rejects page-size preferences outside the supported options', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('settings.preferences.update'), ['history_page_size' => 100])
        ->assertSessionHasErrors('history_page_size');

    expect($user->fresh()->financialSetting->history_page_size)->toBe(10);
});

it('requires the correct password and explicit confirmation before account deletion', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create();
    $this->actingAs($user);

    $this->delete(route('settings.account.destroy'), [
        'current_password' => 'wrong-password',
        'deletion_confirmation' => 'yes',
    ])->assertSessionHasErrors('current_password');

    $this->delete(route('settings.account.destroy'), ['current_password' => 'password'])
        ->assertSessionHasErrors('deletion_confirmation');

    $this->assertModelExists($user->fresh());
    $this->assertDatabaseCount('transactions', 1);
});

it('deletes only the confirmed users account relations, reset token, and database sessions', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ownedCategory = $user->categories()->where('type', 'expense')->firstOrFail();
    $ownedTransaction = Transaction::factory()->for($user)->create(['category_id' => $ownedCategory->id]);
    $otherTransaction = Transaction::factory()->for($other)->create();
    DB::table('password_reset_tokens')->insert([
        ['email' => $user->email, 'token' => 'owner-reset-token', 'created_at' => now()],
        ['email' => $other->email, 'token' => 'other-reset-token', 'created_at' => now()],
    ]);
    DB::table('sessions')->insert([
        ['id' => 'delete-owner-session', 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
        ['id' => 'delete-other-session', 'user_id' => $other->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->actingAs($user)->delete(route('settings.account.destroy'), [
        'current_password' => 'password',
        'deletion_confirmation' => 'yes',
    ])->assertRedirect(route('login'));

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('financial_settings', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('categories', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('transactions', ['id' => $ownedTransaction->id]);
    $this->assertDatabaseHas('users', ['id' => $other->id]);
    $this->assertDatabaseHas('transactions', ['id' => $otherTransaction->id, 'user_id' => $other->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
    $this->assertDatabaseMissing('sessions', ['id' => 'delete-owner-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'delete-other-session', 'user_id' => $other->id]);
});
