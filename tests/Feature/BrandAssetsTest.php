<?php

use App\Models\User;

it('shows the official logo across authentication and application pages', function (): void {
    $logoUrl = asset('images/dompetku-logo-horizontal.png');

    $this->get(route('login'))->assertOk()->assertSee($logoUrl, false);
    $this->get(route('login'))->assertSee('Developed by Nicholas Deva Yaman');
    $this->get(route('register'))->assertOk()->assertSee($logoUrl, false);

    $user = User::factory()->create();

    foreach (['dashboard', 'transactions', 'categories', 'reports', 'history', 'settings'] as $routeName) {
        $this->actingAs($user)->get(route($routeName))
            ->assertOk()
            ->assertSee($logoUrl, false);
    }
});

it('references only available raster assets in the manifest and app shell', function (): void {
    $manifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['icons'])->toHaveCount(3);

    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        $size = (int) explode('x', $icon['sizes'])[0];
        $image = getimagesize($path);

        expect(file_exists($path))->toBeTrue();
        expect($image['mime'])->toBe('image/png');
        expect($image[0])->toBe($size);
        expect($image[1])->toBe($size);
    }

    $logo = getimagesize(public_path('images/dompetku-logo-horizontal.png'));
    $favicon = getimagesize(public_path('favicon.png'));
    $appleTouchIcon = getimagesize(public_path('apple-touch-icon.png'));

    expect($logo['mime'])->toBe('image/png');
    expect($logo[0])->toBeGreaterThan($logo[1]);
    expect($favicon[0])->toBe(48);
    expect($appleTouchIcon[0])->toBe(180);

    $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

    expect($layout)->toContain('favicon.png')
        ->toContain('apple-touch-icon.png')
        ->toContain('site.webmanifest')
        ->toContain('data-app-splash')
        ->toContain("document.documentElement.dataset.dompetkuSplash = 'show'")
        ->toContain("!hasVisited || navigationType === 'reload'")
        ->toContain("sessionStorage.setItem('dompetku-visited', '1')")
        ->toContain('window.setTimeout')
        ->toContain('1200')
        ->toContain('duration-300');

    $appScript = file_get_contents(resource_path('js/app.js'));

    expect($appScript)->toContain("window.dompetkuDismissSplash?.(), 1200")
        ->not->toContain('data-app-splash')
        ->not->toContain("window.addEventListener('load', dismissSplash")
        ->toContain("window.addEventListener('load', () => {");
});
