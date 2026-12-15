<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-stone-50 font-sans text-slate-800 antialiased">
    <div data-connection-notice role="status" aria-live="polite" class="fixed inset-x-3 top-3 z-[80] mx-auto hidden max-w-lg rounded-xl border px-4 py-3 text-sm font-semibold shadow-lg"></div>
    {{ $slot ?? '' }}
    @yield('content')
    @livewireScripts
</body>
</html>
