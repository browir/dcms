{{--
    Header halaman (judul + breadcrumb + subjudul + tombol aksi) sebagai kartu gradasi,
    selaras dengan hero Beranda tetapi lebih tenang: tanpa partikel / animasi.
    - Berlaku untuk semua halaman panel yang punya judul. Beranda tidak terpengaruh karena
      judulnya dikosongkan (widget sapaan berfungsi sebagai header).
    - overflow tetap visible: dropdown aksi header (ActionGroup) tidak di-teleport,
      jadi tidak boleh terpotong. Dekorasi digambar di ::before/::after di dalam kotak.
    - Selector diawali .fi-page dan memakai !important agar menang atas theme-modern
      ("header ringan tanpa blok navy") dan aturan lama di AdminPanelProvider.
--}}
<style>
    .fi-page .fi-header:has(.fi-header-heading) {
        position: relative !important;
        isolation: isolate;
        overflow: visible !important;
        margin: 12px 0 24px !important;
        padding: 26px 30px !important;
        border-radius: 20px !important;
        border: 1px solid rgba(255, 255, 255, .10) !important;
        background:
            radial-gradient(520px 220px at 100% 0%, rgba(96, 165, 250, .35), transparent 70%),
            radial-gradient(420px 200px at 0% 100%, rgba(129, 140, 248, .28), transparent 70%),
            linear-gradient(120deg, #0b1f4d 0%, #16337a 48%, #2152c9 100%) !important;
        box-shadow: 0 18px 40px -18px rgba(15, 40, 110, .55), 0 2px 6px rgba(15, 23, 42, .08) !important;
        animation: none !important;
        align-items: center !important;
        gap: 16px 24px !important;
    }

    /* Pola titik halus di sisi kanan + kilau garis atas */
    .fi-page .fi-header:has(.fi-header-heading)::before {
        content: '' !important;
        display: block !important;
        position: absolute !important;
        inset: 0 !important;
        z-index: -1 !important;
        border-radius: inherit !important;
        background-image: radial-gradient(rgba(255, 255, 255, .22) 1px, transparent 1.2px) !important;
        background-size: 18px 18px !important;
        -webkit-mask-image: linear-gradient(90deg, transparent 45%, #000 100%);
                mask-image: linear-gradient(90deg, transparent 45%, #000 100%);
        opacity: .55 !important;
        animation: none !important;
        pointer-events: none;
    }
    .fi-page .fi-header:has(.fi-header-heading)::after {
        content: '';
        position: absolute;
        inset: 0 0 auto 0;
        height: 1px;
        z-index: -1;
        border-radius: inherit;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .45), transparent);
        pointer-events: none;
    }

    /* ── Teks ── */
    .fi-page .fi-header:has(.fi-header-heading) .fi-header-heading {
        color: #fff !important;
        font-size: 26px !important;
        font-weight: 800 !important;
        letter-spacing: -.02em !important;
        text-shadow: 0 1px 2px rgba(0, 0, 0, .15);
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-header-subheading {
        color: rgba(226, 236, 255, .82) !important;
        font-size: 13.5px !important;
        margin-top: 6px !important;
        max-width: 72ch;
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-breadcrumbs { margin-bottom: 8px !important; }
    .fi-page .fi-header:has(.fi-header-heading) .fi-breadcrumbs *,
    .fi-page .fi-header:has(.fi-header-heading) .fi-breadcrumbs-item-label {
        color: rgba(191, 213, 255, .85) !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        letter-spacing: .02em;
    }
    .fi-page .fi-header:has(.fi-header-heading) a.fi-breadcrumbs-item-label:hover { color: #fff !important; }
    .fi-page .fi-header:has(.fi-header-heading) .fi-breadcrumbs-item-separator { color: rgba(191, 213, 255, .5) !important; }

    /* ── Tombol aksi ──
       Sekunder (info / gray): kaca transparan. Utama (primary): putih dengan teks biru.
       Warna lain (success / warning / danger) tetap, diberi garis halus agar terbaca di latar gelap. */
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn {
        min-height: 40px;
        border-radius: 12px !important;
        transition: background-color .18s ease, color .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease !important;
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn:hover { transform: translateY(-1px); }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn:active { transform: translateY(0); }

    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-info,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-gray {
        background: rgba(255, 255, 255, .12) !important;
        color: #fff !important;
        border: 1px solid rgba(255, 255, 255, .24) !important;
        box-shadow: none !important;
        -webkit-backdrop-filter: blur(6px);
                backdrop-filter: blur(6px);
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-info:hover,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-gray:hover {
        background: rgba(255, 255, 255, .2) !important;
        border-color: rgba(255, 255, 255, .4) !important;
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-info *,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-gray *,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-info .fi-icon,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-gray .fi-icon { color: #fff !important; }

    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-primary {
        background: #fff !important;
        color: #1d4ed8 !important;
        border: 1px solid #fff !important;
        box-shadow: 0 6px 16px -6px rgba(0, 0, 0, .35) !important;
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-primary *,
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-primary .fi-icon { color: #1d4ed8 !important; }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn.fi-color-primary:hover {
        background: #eff6ff !important;
        box-shadow: 0 10px 22px -8px rgba(0, 0, 0, .45) !important;
    }

    .fi-page .fi-header:has(.fi-header-heading) .fi-btn:is(.fi-color-success, .fi-color-warning, .fi-color-danger) {
        box-shadow: 0 0 0 1px rgba(255, 255, 255, .25), 0 6px 16px -8px rgba(0, 0, 0, .4) !important;
    }
    .fi-page .fi-header:has(.fi-header-heading) .fi-btn:focus-visible {
        outline: 2px solid #bfdbfe !important;
        outline-offset: 2px;
    }

    /* Ikon-tombol (mis. menu ⋯ di header) */
    .fi-page .fi-header:has(.fi-header-heading) .fi-icon-btn { color: #fff !important; }
    .fi-page .fi-header:has(.fi-header-heading) .fi-icon-btn:hover { background: rgba(255, 255, 255, .14) !important; }

    /* ── Mode gelap: gradasi lebih dalam, garis biru halus ── */
    html.dark .fi-page .fi-header:has(.fi-header-heading) {
        border-color: rgba(96, 165, 250, .22) !important;
        background:
            radial-gradient(520px 220px at 100% 0%, rgba(59, 130, 246, .30), transparent 70%),
            radial-gradient(420px 200px at 0% 100%, rgba(139, 92, 246, .22), transparent 70%),
            linear-gradient(120deg, #0a1736 0%, #122a63 50%, #1b3f9e 100%) !important;
        box-shadow: 0 18px 40px -18px rgba(0, 0, 0, .7), 0 0 0 1px rgba(255, 255, 255, .03) inset !important;
    }

    /* ── Mobile ── */
    @media (max-width: 767.98px) {
        .fi-page .fi-header:has(.fi-header-heading) {
            padding: 18px 16px !important;
            margin: 8px 0 16px !important;
            border-radius: 16px !important;
        }
        .fi-page .fi-header:has(.fi-header-heading) .fi-header-heading { font-size: 21px !important; }
        .fi-page .fi-header:has(.fi-header-heading) .fi-header-subheading { font-size: 12.5px !important; }
        .fi-page .fi-header:has(.fi-header-heading) .fi-btn { min-height: 36px; border-radius: 10px !important; }
    }

    @media print {
        .fi-page .fi-header:has(.fi-header-heading) {
            background: none !important; box-shadow: none !important; border: 0 !important; padding: 0 !important;
        }
        .fi-page .fi-header:has(.fi-header-heading)::before,
        .fi-page .fi-header:has(.fi-header-heading)::after { display: none !important; }
        .fi-page .fi-header:has(.fi-header-heading) .fi-header-heading { color: #000 !important; text-shadow: none; }
    }
</style>
