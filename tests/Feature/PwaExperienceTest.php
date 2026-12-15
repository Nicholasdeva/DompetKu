<?php

use App\Models\User;

it('defines a standalone DompetKu manifest with available install icons', function (): void {
    $manifestPath = public_path('site.webmanifest');
    $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

    expect(file_exists($manifestPath))->toBeTrue()
        ->and($manifest['name'])->toBe('DompetKu')
        ->and($manifest['short_name'])->toBe('DompetKu')
        ->and($manifest['start_url'])->toBe('/dashboard')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['orientation'])->toBe('any')
        ->and($manifest['theme_color'])->toBe('#102a43')
        ->and($manifest['background_color'])->toBe('#fafaf9');

    foreach ($manifest['icons'] as $icon) {
        $iconPath = public_path(ltrim($icon['src'], '/'));

        expect(file_exists($iconPath))->toBeTrue();
        expect(getimagesize($iconPath)['mime'])->toBe('image/png');
    }

    $maskableIcon = collect($manifest['icons'])->firstWhere('purpose', 'maskable');

    expect($maskableIcon)->not->toBeNull()
        ->and($maskableIcon['sizes'])->toBe('512x512');
});

it('pre-caches only static assets and serves offline fallback for failed navigations', function (): void {
    $serviceWorkerPath = public_path('sw.js');
    $offlinePagePath = public_path('offline.html');
    $serviceWorker = file_get_contents($serviceWorkerPath);

    expect(file_exists($serviceWorkerPath))->toBeTrue()
        ->and(file_exists($offlinePagePath))->toBeTrue()
        ->and($serviceWorker)->toContain("const CACHE_PREFIX = 'dompetku-static-'")
        ->toContain('cache.addAll(STATIC_ASSETS)')
        ->toContain('STATIC_ASSETS.includes(requestUrl.pathname)')
        ->toContain("event.request.mode === 'navigate'")
        ->toContain("cache.match('/offline.html')");

    expect($serviceWorker)->not->toContain("'/dashboard'")
        ->not->toContain("'/transactions'")
        ->not->toContain("'/history'")
        ->not->toContain("'/reports'")
        ->not->toContain("'/settings'")
        ->not->toContain('cache.put(')
        ->not->toContain('cache.add(event.request)');
});

it('keeps financial application routes protected while offline support is enabled', function (): void {
    foreach (['dashboard', 'transactions', 'categories', 'reports', 'history', 'settings'] as $routeName) {
        $this->get(route($routeName))->assertRedirect(route('login'));
    }

    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('shows platform-specific installation guidance in settings', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('settings', ['section' => 'installation']))
        ->assertOk()
        ->assertSee('data-pwa-installation', false)
        ->assertSee('data-pwa-install-button', false)
        ->assertSee('Android / Chrome')
        ->assertSee('iPhone / iPad / Safari')
        ->assertSee('Add to Home Screen')
        ->assertSee('aria-label="Navigasi utama"', false)
        ->assertSee('aria-current="page"', false);
});
