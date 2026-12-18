<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="google-site-verification" content="m7VRtFjExgm6uWs0TzeWnLKHlKN_iB0q2ChQkktn1bc" />
    <meta name="theme-color" content="#102a43">
    <title>{{ $seoTitle ?? (($title ?? 'DompetKu').' · DompetKu') }}</title>
    @if (! empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
        <meta property="og:title" content="{{ $seoTitle ?? (($title ?? 'DompetKu').' · DompetKu') }}">
        <meta property="og:description" content="{{ $metaDescription }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ $canonicalUrl ?? '' }}">
        <meta property="og:site_name" content="DompetKu">
    @endif
    @if (! empty($canonicalUrl))
        <link rel="canonical" href="{{ $canonicalUrl }}">
    @endif
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <script>
        (() => {
            try {
                const navigationType = performance.getEntriesByType('navigation')[0]?.type;
                const hasVisited = sessionStorage.getItem('dompetku-visited') === '1';
                const showSplash = !hasVisited || navigationType === 'reload';
                sessionStorage.setItem('dompetku-visited', '1');

                if (showSplash) {
                    document.documentElement.dataset.dompetkuSplash = 'show';
                    window.dompetkuDismissSplash = () => {
                        const splash = document.querySelector('[data-app-splash]');

                        if (!splash || splash.dataset.dismissing === 'true') {
                            if (!splash) {
                                document.documentElement.removeAttribute('data-dompetku-splash');
                            }

                            return;
                        }

                        splash.dataset.dismissing = 'true';
                        splash.classList.add('opacity-0');
                        window.setTimeout(() => {
                            splash.remove();
                            document.documentElement.removeAttribute('data-dompetku-splash');
                        }, 300);
                    };

                    window.setTimeout(window.dompetkuDismissSplash, 1200);
                }
            } catch {
                document.documentElement.removeAttribute('data-dompetku-splash');
            }
        })();
    </script>
    <style>
        html[data-dompetku-splash="show"] [data-app-splash] {
            display: grid;
            transition: opacity 300ms ease;
        }

        html[data-dompetku-splash="show"] [data-app-splash].opacity-0 { opacity: 0; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-stone-50 font-sans text-slate-800 antialiased">
    <div data-app-splash class="pointer-events-none fixed inset-0 z-[100] hidden place-items-center bg-navy-950 px-6 text-center text-white opacity-100 transition-opacity duration-300" aria-hidden="true">
        <div class="flex flex-col items-center">
            <img src="{{ asset('images/dompetku-logo-horizontal.png') }}" alt="" width="507" height="121" fetchpriority="high" class="mb-6 h-auto w-56 max-w-[70vw] object-contain sm:w-64">
            <p class="text-lg font-semibold tracking-wide">DompetKu</p>
            <span class="mt-6 size-1.5 animate-pulse rounded-full bg-emerald-400"></span>
        </div>
    </div>
    <div data-connection-notice role="status" aria-live="polite" class="fixed inset-x-3 top-3 z-[80] mx-auto hidden max-w-lg rounded-xl border px-4 py-3 text-sm font-semibold shadow-lg"></div>
    {{ $slot ?? '' }}
    @yield('content')
    @livewireScripts
</body>
</html>
