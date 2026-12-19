{{--
    Transisi halus antar menu (mode SPA / wire:navigate).

    Alur:
    1. livewire:navigate   → state "leaving": konten lama meredup & turun sedikit (opacity + transform saja,
                              tanpa blur, supaya ringan di GPU).
    2. livewire:navigating → lewat e.detail.onSwap(): tepat setelah body baru dipasang, state "entering":
                              header & blok konten muncul bergiliran dari bawah. Karena dipasang sebelum
                              browser melukis halaman baru, tidak ada kedipan konten tanpa animasi.
    3. State dilepas setelah animasi selesai (tanpa "forwards": tidak ada transform tersisa yang
       mengurung modal position:fixed).

    Catatan: saat navigasi, Livewire menimpa SEMUA atribut <html> dengan milik halaman baru
    (replaceHtmlAttributes), jadi kelas state di <html> ikut terhapus. MutationObserver di bawah
    memasangnya kembali seketika (microtask, sebelum paint).
--}}
<style>
    /* Matikan animasi masuk lama agar tidak dobel / bertabrakan */
    html.dcms-pt .fi-page,
    html.dcms-pt .fi-header,
    html.dcms-pt .fi-ta { animation: none !important; }

    /* ── Keluar ── */
    html.dcms-pt .fi-main {
        transition: opacity .2s ease-out, transform .2s ease-out;
    }
    html.dcms-pt.dcms-nav-leaving .fi-main {
        opacity: .4;
        transform: translateY(4px);
        pointer-events: none;
        will-change: opacity, transform;
    }

    /* ── Masuk: header lalu blok konten bergiliran ── */
    html.dcms-pt.dcms-nav-entering .fi-main { transition: none; }
    html.dcms-pt.dcms-nav-entering .fi-breadcrumbs,
    html.dcms-pt.dcms-nav-entering .fi-header,
    html.dcms-pt.dcms-nav-entering .fi-page-sub-navigation-tabs,
    html.dcms-pt.dcms-nav-entering .fi-page-content > * {
        animation: dcms-pt-in .5s cubic-bezier(.22, 1, .36, 1) both !important;
        will-change: opacity, transform;
    }
    html.dcms-pt.dcms-nav-entering .fi-header { animation-delay: .02s !important; }
    html.dcms-pt.dcms-nav-entering .fi-page-content > *:nth-child(1) { animation-delay: .05s !important; }
    html.dcms-pt.dcms-nav-entering .fi-page-content > *:nth-child(2) { animation-delay: .09s !important; }
    html.dcms-pt.dcms-nav-entering .fi-page-content > *:nth-child(3) { animation-delay: .13s !important; }
    html.dcms-pt.dcms-nav-entering .fi-page-content > *:nth-child(4) { animation-delay: .17s !important; }
    html.dcms-pt.dcms-nav-entering .fi-page-content > *:nth-child(n+5) { animation-delay: .2s !important; }

    @keyframes dcms-pt-in {
        from { opacity: 0; transform: translate3d(0, 12px, 0); }
        to   { opacity: 1; transform: none; }
    }

    /* ── Bar progres navigasi (Livewire memakai #nprogress) ── */
    #nprogress .bar {
        height: 3px !important;
        background: linear-gradient(90deg, #6366f1, #3b82f6, #22d3ee, #a855f7) !important;
        background-size: 200% 100% !important;
        animation: dcms-pt-bar 1.2s linear infinite;
        box-shadow: 0 0 10px rgba(59, 130, 246, .7), 0 0 4px rgba(168, 85, 247, .6) !important;
        z-index: 100000 !important;
    }
    #nprogress .peg { box-shadow: 0 0 14px #3b82f6, 0 0 6px #a855f7 !important; }
    #nprogress .spinner { display: none !important; }
    @keyframes dcms-pt-bar { to { background-position: -200% 0; } }

    @media (prefers-reduced-motion: reduce) {
        html.dcms-pt .fi-main { transition: opacity .15s ease; }
        html.dcms-pt.dcms-nav-leaving .fi-main { transform: none; }
        html.dcms-pt.dcms-nav-entering .fi-breadcrumbs,
        html.dcms-pt.dcms-nav-entering .fi-header,
        html.dcms-pt.dcms-nav-entering .fi-page-sub-navigation-tabs,
        html.dcms-pt.dcms-nav-entering .fi-page-content > * { animation: none !important; }
        #nprogress .bar { animation: none; }
    }
</style>

<script>
(function () {
    'use strict';
    if (window.__dcmsPageTransition) return;
    window.__dcmsPageTransition = true;

    var root = document.documentElement;
    var state = null;          // null | 'leaving' | 'entering'
    var leaveTimer = null, enterTimer = null;

    function apply() {
        root.classList.add('dcms-pt');
        root.classList.toggle('dcms-nav-leaving', state === 'leaving');
        root.classList.toggle('dcms-nav-entering', state === 'entering');
    }

    // Pasang ulang kelas bila Livewire menimpa atribut <html> saat swap halaman
    new MutationObserver(function () {
        if (!root.classList.contains('dcms-pt') ||
            (state === 'leaving' && !root.classList.contains('dcms-nav-leaving')) ||
            (state === 'entering' && !root.classList.contains('dcms-nav-entering'))) {
            apply();
        }
    }).observe(root, { attributes: true, attributeFilter: ['class'] });

    function enter() {
        clearTimeout(leaveTimer);
        clearTimeout(enterTimer);
        // Restart animasi bila navigasi beruntun
        state = null; apply();
        void root.offsetWidth;
        state = 'entering'; apply();
        enterTimer = setTimeout(function () { state = null; apply(); }, 900);
    }

    document.addEventListener('livewire:navigate', function () {
        clearTimeout(enterTimer);
        state = 'leaving'; apply();
        // Pengaman: jangan biarkan halaman redup bila navigasi gagal/dibatalkan
        clearTimeout(leaveTimer);
        leaveTimer = setTimeout(function () { if (state === 'leaving') { state = null; apply(); } }, 4000);
    });

    var swapped = false;
    document.addEventListener('livewire:navigating', function (e) {
        swapped = false;
        if (e.detail && typeof e.detail.onSwap === 'function') {
            e.detail.onSwap(function () { swapped = true; enter(); });
        }
    });

    // Muat awal & cadangan bila onSwap tidak tersedia
    document.addEventListener('livewire:navigated', function () {
        if (!swapped) enter();
        swapped = false;
    });

    apply();
})();
</script>
