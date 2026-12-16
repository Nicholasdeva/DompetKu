<?php

use App\Models\Transaction;
use App\Models\User;

it('renders the same text-only desktop sidebar on every internal page', function (): void {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->for($user)->create();
    $menu = [
        'dashboard' => 'Dashboard',
        'transactions' => 'Transaksi',
        'categories' => 'Kategori',
        'reports' => 'Laporan',
        'history' => 'Riwayat',
        'settings' => 'Pengaturan',
    ];

    $pageUrls = array_map(route(...), ['dashboard', 'transactions', 'categories', 'reports', 'history']);
    $pageUrls[] = route('history.show', $transaction);

    foreach ($pageUrls as $pageUrl) {
        $response = $this->actingAs($user)->get($pageUrl)->assertOk();
        $content = $response->getContent();
        preg_match('/<aside\\b[^>]*>(.*?)<\\/aside>/s', $content, $matches);
        $menuPositions = [];

        expect($matches[1] ?? null)->not->toBeNull();
        expect($matches[0])
            ->toContain('fixed inset-y-0 left-0')
            ->toContain('h-screen min-h-screen w-[250px]')
            ->toContain('overflow-y-auto');
        expect($content)->toContain('<main class="min-w-0 lg:ml-[250px]">');
        expect($matches[1])->toContain('images/dompetku-logo-horizontal.png');
        expect($matches[1])->not->toContain('size-7 place-items-center');

        foreach ($menu as $routeName => $label) {
            $menuPositions[] = strpos($matches[1], 'href="'.route($routeName).'"');

            expect($matches[1])
                ->toContain($label)
                ->toContain('href="'.route($routeName).'"');
        }

        $orderedMenuPositions = $menuPositions;
        sort($orderedMenuPositions);

        expect($menuPositions)->toBe($orderedMenuPositions);
    }
});

it('renders only the selected settings subpage with its matching form', function (): void {
    $user = User::factory()->create();
    $sections = [
        'profile' => ['name="email"', 'name="name"'],
        'security' => ['current_password', 'password_confirmation'],
        'finance' => ['opening_balance', 'opening_balance_date'],
        'preferences' => ['history_page_size'],
        'installation' => ['data-pwa-installation', 'Android / Chrome', 'iPhone / iPad / Safari'],
        'account' => ['deletion_confirmation', 'current_password'],
        'support' => ['mailto:halo.dompetku@gmail.com', 'Tulis email bantuan'],
    ];
    $otherSectionFields = [
        'profile' => ['current_password', 'opening_balance', 'history_page_size'],
        'security' => ['name="email"', 'opening_balance', 'history_page_size'],
        'finance' => ['name="email"', 'current_password', 'history_page_size'],
        'preferences' => ['name="email"', 'current_password', 'opening_balance'],
        'installation' => ['name="email"', 'current_password', 'opening_balance'],
        'account' => ['name="email"', 'opening_balance', 'history_page_size'],
        'support' => ['name="email"', 'opening_balance', 'history_page_size'],
    ];

    foreach ($sections as $section => $visibleFields) {
        $content = $this->actingAs($user)->get(route('settings', ['section' => $section]))
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->getContent();

        expect(substr_count($content, '<section '))->toBe(1);

        foreach ($visibleFields as $field) {
            expect($content)->toContain($field);
        }

        foreach ($otherSectionFields[$section] as $field) {
            expect($content)->not->toContain($field);
        }

        foreach (array_keys($sections) as $navigationSection) {
            expect($content)->toContain(route('settings', ['section' => $navigationSection]));
        }
    }
});

it('keeps mobile navigation to five destinations and manages categories from settings', function (): void {
    $user = User::factory()->create();

    $content = $this->actingAs($user)->get(route('settings', ['section' => 'categories']))
        ->assertOk()
        ->assertSee('Kelola kategori pemasukan dan pengeluaranmu.')
        ->assertSee('Pengelompokan')
        ->assertSee('Tambah kategori')
        ->getContent();

    preg_match('/<nav aria-label="Navigasi utama"[^>]*>(.*?)<\/nav>/s', $content, $matches);

    expect($matches[1] ?? '')->toContain('Beranda')
        ->toContain('Catat')
        ->toContain('Laporan')
        ->toContain('Riwayat')
        ->toContain('Pengaturan')
        ->not->toContain('Kategori')
        ->not->toContain('>H<')
        ->toContain('<svg');

    expect(substr_count($matches[1] ?? '', '<a '))->toBe(5);
    expect($content)->toContain(route('settings', ['section' => 'categories']));
});

it('defaults invalid settings sections to the profile and keeps the selection in the URL', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('settings', ['section' => 'unknown']))
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('name="email"', false)
        ->assertDontSee('name="current_password"', false);

    $this->get(route('settings', ['section' => 'preferences']))
        ->assertOk()
        ->assertSee('name="history_page_size"', false)
        ->assertDontSee('name="email"', false);
});
