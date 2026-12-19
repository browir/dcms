{{--
    Transisi halus antar menu (mode SPA / wire:navigate).

    Alur:
    1. livewire:navigate  → <html> diberi .dcms-nav-leaving: konten lama meredup, sedikit blur
       dan turun. Tidak sampai hilang total, jadi bila jaringan lambat halaman tidak kosong.
    2. livewire:navigated → .dcms-nav-leaving dilepas, .dcms-nav-entering dipasang: header lalu
       blok-blok konten muncul bergiliran (stagger) dari bawah.
    3. Kelas entering dilepas setelah animasi selesai. Animasi tanpa "forwards" agar tidak ada
       transform tersisa yang mengurung modal position:fixed.
    Bar progres Livewire diganti gradasi bercahaya. Menghormati prefers-reduced-motion.
--}}
<style>
    /* Matikan animasi lama .fi-page agar tidak dobel dengan stagger di bawah */
    html.dcms-pt .fi-page { animation: none !important; }

    /* ── Keluar ── */
    html.dcms-pt .fi-main {
        transition: opacity .22s ease, filter .22s ease, transform .22s cubic-bezier(.4, 0, .2, 1);
    }
    html.dcms-nav-leaving .fi-main {
        opacity: .35;
        filter: blur(3px) saturate(.9);
        transform: translateY(6px) scale(.995);
        pointer-events: none;
    }

    /* ── Masuk: header lalu blok konten bergiliran ── */
    html.dcms-nav-entering .fi-header,
    html.dcms-nav-entering .fi-page-content > *,
    html.dcms-nav-entering .fi-page-sub-navigation-tabs,
    html.dcms-nav-entering .fi-breadcrumbs {
        animation: dcms-pt-in .55s cubic-bezier(.16, 1, .3, 1) both;
    }
    html.dcms-nav-entering .fi-breadcrumbs { animation-delay: 0s; }
    html.dcms-nav-entering .fi-header { animation-delay: .03s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(1) { animation-delay: .08s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(2) { animation-delay: .14s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(3) { animation-delay: .20s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(4) { animation-delay: .26s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(5) { animation-delay: .32s; }
    html.dcms-nav-entering .fi-page-content > *:nth-child(n+6) { animation-delay: .36s; }

    @keyframes dcms-pt-in {
        from { opacity: 0; transform: translateY(14px); filter: blur(4px); }
        to   { opacity: 1; transform: none; filter: none; }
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
        html.dcms-nav-leaving .fi-main { filter: none; transform: none; }
        html.dcms-nav-entering .fi-header,
        html.dcms-nav-entering .fi-page-content > *,
        html.dcms-nav-entering .fi-page-sub-navigation-tabs,
        html.dcms-nav-entering .fi-breadcrumbs { animation: none !important; }
        #nprogress .bar { animation: none; }
    }
</style>

<script>
(function () {
    'use strict';
    if (window.__dcmsPageTransition) return;
    window.__dcmsPageTransition = true;

    var root = document.documentElement;
    var leaveTimer = null, enterTimer = null;
    root.classList.add('dcms-pt');

    function enter() {
        clearTimeout(leaveTimer);
        clearTimeout(enterTimer);
        root.classList.remove('dcms-nav-leaving');
        // Paksa restart animasi bila navigasi beruntun
        root.classList.remove('dcms-nav-entering');
        void root.offsetWidth;
        root.classList.add('dcms-nav-entering');
        enterTimer = setTimeout(function () { root.classList.remove('dcms-nav-entering'); }, 1000);
    }

    document.addEventListener('livewire:navigate', function () {
        clearTimeout(enterTimer);
        root.classList.remove('dcms-nav-entering');
        root.classList.add('dcms-nav-leaving');
        // Pengaman: jangan biarkan halaman redup bila navigasi gagal/dibatalkan
        clearTimeout(leaveTimer);
        leaveTimer = setTimeout(function () { root.classList.remove('dcms-nav-leaving'); }, 4000);
    });

    document.addEventListener('livewire:navigated', enter);
})();
</script>
