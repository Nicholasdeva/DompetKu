@props([
    'href' => null,
    'imageClass' => 'h-9 w-auto',
    'surface' => false,
])

<a href="{{ $href ?? route('dashboard') }}" {{ $attributes->class(['inline-flex min-w-0 items-center justify-center', 'rounded-xl bg-white px-2 py-1.5' => $surface]) }}>
    <img src="{{ asset('images/dompetku-logo-horizontal.png') }}" alt="DompetKu" width="507" height="121" class="{{ $imageClass }} max-w-full object-contain">
</a>
