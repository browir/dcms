{{--
    Latar panel: kanvas netral bergaya korporat.
    - Statis: tanpa gumpalan warna, objek melayang, kilau, maupun parallax.
    - Hanya grid garis sangat halus di area atas yang memudar ke bawah, memberi struktur
      tanpa menarik perhatian dari konten.
    - Warna dasar tetap dari html::before (theme-modern / theme-dark).
--}}
<div class="dcms-bg" aria-hidden="true"></div>

<style>
    .dcms-bg {
        position: fixed; inset: 0; z-index: -1; pointer-events: none;
        --grid-line: rgba(15, 23, 42, .045);
        background-image:
            linear-gradient(var(--grid-line) 1px, transparent 1px),
            linear-gradient(90deg, var(--grid-line) 1px, transparent 1px);
        background-size: 48px 48px;
        background-position: -1px -1px;
        -webkit-mask-image: linear-gradient(180deg, #000 0, rgba(0, 0, 0, .55) 220px, transparent 520px);
                mask-image: linear-gradient(180deg, #000 0, rgba(0, 0, 0, .55) 220px, transparent 520px);
    }
    html.dark .dcms-bg { --grid-line: rgba(148, 163, 184, .06); }

    /* Konten di atas latar: lapisan layout tidak boleh menutupinya dengan warna solid */
    html.dark body .fi-layout,
    html.dark body .fi-main { background-color: transparent !important; }

    @media (max-width: 767.98px) {
        .dcms-bg { background-size: 36px 36px; }
    }
    @media print { .dcms-bg { display: none !important; } }
</style>
