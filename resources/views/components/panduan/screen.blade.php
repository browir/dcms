@props(['url' => '/admin', 'nav' => null, 'active' => null])

{{-- Ilustrasi layar aplikasi (mockup) untuk panduan. --}}
<div class="pg-screen" aria-hidden="true">
    <div class="pg-bar">
        <span class="pg-dot" style="background:#f87171"></span>
        <span class="pg-dot" style="background:#fbbf24"></span>
        <span class="pg-dot" style="background:#34d399"></span>
        <span class="pg-url">{{ $url }}</span>
    </div>
    @if ($nav)
        <div class="pg-nav">
            <span class="pg-brand">DCMS</span>
            @foreach ($nav as $item)
                <span class="pg-navitem {{ $item === $active ? 'is-active' : '' }}">{{ $item }}</span>
            @endforeach
            <span class="pg-bell">🔔</span>
        </div>
    @endif
    <div class="pg-body">
        {{ $slot }}
    </div>
</div>
