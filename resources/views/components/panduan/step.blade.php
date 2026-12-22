@props(['n', 'title'])

{{-- Satu langkah panduan: teks di kiri, ilustrasi layar di kanan. --}}
<div class="pg-step">
    <div class="pg-step-text">
        <div class="pg-step-head">
            <span class="pg-num">{{ $n }}</span>
            <h3 class="pg-step-title">{{ $title }}</h3>
        </div>
        <div class="pg-step-desc">{{ $slot }}</div>
    </div>
    <div class="pg-step-mock">
        {{ $mock }}
    </div>
</div>
