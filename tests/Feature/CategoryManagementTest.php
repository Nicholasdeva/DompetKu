<?php

use App\Livewire\Auth\RegisterForm;
use App\Livewire\Categories\CategoryManager;
use App\Livewire\Transactions\TransactionIndex;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('creates all default categories when a user registers', function (): void {
    Mail::fake();
    $this->post('/register', [
        'name' => 'Dewi Putri',
        'email' => 'dewi@example.test',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
    ])->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'dewi@example.test')->firstOrFail();

    expect($user->categories()->where('type', 'income')->pluck('name')->all())
        ->toEqualCanonicalizing(['Gaji', 'Bonus', 'Bisnis', 'Hadiah', 'Lainnya'])
        ->and($user->categories()->where('type', 'expense')->pluck('name')->all())
        ->toEqualCanonicalizing(['Makanan', 'Transportasi', 'Belanja', 'Tagihan', 'Kesehatan', 'Hiburan', 'Pendidikan', 'Lainnya']);
});

it('seeds defaults idempotently for existing users', function (): void {
    $user = User::factory()->create();
    $user->categories()->delete();

    Artisan::call('categories:seed-defaults');
    Artisan::call('categories:seed-defaults');

    expect($user->categories()->count())->toBe(13);
});

it('also creates defaults when a user registers through Livewire', function (): void {
    Mail::fake();
    Livewire::test(RegisterForm::class)
        ->set('name', 'Rina Putri')
        ->set('email', 'rina@example.test')
        ->set('password', 'SecurePass123!')
        ->set('password_confirmation', 'SecurePass123!')
        ->call('register')
        ->assertRedirect(route('verification.notice'));

    expect(User::where('email', 'rina@example.test')->firstOrFail()->categories()->count())->toBe(13);
});

it('renders the authenticated category management page', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('categories'))
        ->assertOk()
        ->assertSee('Kategori')
        ->assertSee('Gaji')
        ->assertSee('Makanan');
});

it('allows a user to create a category with an icon and color', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(CategoryManager::class)
        ->call('create')
        ->set('name', 'Freelance')
        ->set('type', 'income')
        ->set('icon', '🎨')
        ->set('color', '#2563EB')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('categories', [
        'user_id' => $user->id,
        'name' => 'Freelance',
        'type' => 'income',
        'icon' => '🎨',
        'color' => '#2563EB',
        'is_active' => true,
    ]);
});

it('allows a user to edit a category name, icon, and color', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('name', 'Gaji')->firstOrFail();
    $this->actingAs($user);

    Livewire::test(CategoryManager::class)
        ->call('edit', $category->id)
        ->set('name', 'Gaji utama')
        ->set('icon', '💰')
        ->set('color', '#047857')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Gaji utama', 'icon' => '💰', 'color' => '#047857']);
});

it('allows a user to deactivate a category', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('name', 'Makanan')->firstOrFail();
    $this->actingAs($user);

    Livewire::test(CategoryManager::class)->call('toggleActive', $category->id);

    expect($category->fresh()->is_active)->toBeFalse();
});

it('does not show or allow access to another users category', function (): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $category = $owner->categories()->create(['name' => 'Rahasia', 'type' => 'expense']);
    $this->actingAs($otherUser);

    Livewire::test(CategoryManager::class)
        ->assertDontSee('Rahasia')
        ->call('edit', $category->id)
        ->assertNotFound();

    Livewire::test(CategoryManager::class)
        ->call('toggleActive', $category->id)
        ->assertNotFound();
});

it('rejects a duplicate category name for the same user and type', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(CategoryManager::class)
        ->call('create')
        ->set('name', 'Gaji')
        ->set('type', 'income')
        ->call('save')
        ->assertHasErrors('name');

    expect($user->categories()->where('name', 'Gaji')->where('type', 'income')->count())->toBe(1);
});

it('does not allow an income category on an expense transaction', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('type', 'income')->firstOrFail();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('type', 'expense')
        ->set('categoryId', $category->id)
        ->set('amount', '25000')
        ->set('transactionDate', '2026-12-10')
        ->call('save')
        ->assertHasErrors('categoryId');

    expect($user->transactions()->count())->toBe(0);
});

it('does not allow an expense category on an income transaction', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('type', 'expense')->firstOrFail();
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('type', 'income')
        ->set('categoryId', $category->id)
        ->set('amount', '50000')
        ->set('transactionDate', '2026-12-10')
        ->call('save')
        ->assertHasErrors('categoryId');

    expect($user->transactions()->count())->toBe(0);
});

it('does not allow an inactive category on a new transaction', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('type', 'expense')->firstOrFail();
    $category->update(['is_active' => false]);
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->set('type', 'expense')
        ->set('categoryId', $category->id)
        ->set('amount', '25000')
        ->set('transactionDate', '2026-12-10')
        ->call('save')
        ->assertHasErrors('categoryId');
});

it('only offers active categories matching the selected transaction type', function (): void {
    $user = User::factory()->create();
    $incomeCategory = $user->categories()->where('type', 'income')->firstOrFail();
    $expenseCategory = $user->categories()->where('type', 'expense')->firstOrFail();
    $inactiveCategory = $user->categories()->where('type', 'expense')->skip(1)->firstOrFail();
    $inactiveCategory->update(['is_active' => false]);
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->call('create')
        ->assertSeeHtml('value="'.$expenseCategory->id.'"')
        ->assertDontSeeHtml('value="'.$incomeCategory->id.'"')
        ->assertDontSeeHtml('value="'.$inactiveCategory->id.'"')
        ->set('type', 'income')
        ->assertSeeHtml('value="'.$incomeCategory->id.'"')
        ->assertDontSeeHtml('value="'.$expenseCategory->id.'"');
});

it('preserves transactions and deactivates a category when deletion is requested', function (): void {
    $user = User::factory()->create();
    $category = $user->categories()->where('name', 'Makanan')->firstOrFail();
    $transaction = Transaction::factory()->for($user)->create(['category_id' => $category->id]);
    $this->actingAs($user);

    Livewire::test(CategoryManager::class)
        ->call('requestDelete', $category->id)
        ->assertSee('digunakan oleh 1 transaksi')
        ->call('delete');

    expect($category->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'category_id' => $category->id]);
});

it('displays old transactions that do not have a category', function (): void {
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create([
        'category_id' => null,
        'description' => 'Catatan tanpa kategori lama',
    ]);
    $this->actingAs($user);

    Livewire::test(TransactionIndex::class)
        ->assertSee('Catatan tanpa kategori lama')
        ->assertSee('Tanpa kategori');
});
