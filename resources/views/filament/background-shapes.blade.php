{{--
    Latar dekoratif panel: aurora lembut + grid halus + objek bertema rapat & dokumen
    (meja rapat, kalender, notulen, papan presentasi, surat, dll.) yang melayang pelan.
    - Murni dekorasi: aria-hidden, pointer-events none, di belakang semua konten.
    - @persist: tidak di-render ulang saat navigasi SPA, jadi animasi tidak "loncat".
    - Parallax mengikuti kursor hanya di desktop; nonaktif bila prefers-reduced-motion.
--}}
@persist('dcms-bg-shapes')
<div class="dcms-bg" aria-hidden="true">
    <div class="dcms-bg-aurora">
        <span class="dcms-blob dcms-blob-1"></span>
        <span class="dcms-blob dcms-blob-2"></span>
        <span class="dcms-blob dcms-blob-3"></span>
        <span class="dcms-blob dcms-blob-4"></span>
    </div>
    <div class="dcms-bg-grid"></div>

    <div class="dcms-bg-objects">
        {{-- Meja rapat (tampak atas) --}}
        <div class="dcms-obj" style="--x:4%; --y:20%; --w:150px; --d:13s; --r:-6deg; --depth:18;">
            <svg viewBox="0 0 140 110" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <rect class="f" x="28" y="34" width="84" height="42" rx="21" />
                <rect class="a" x="50" y="48" width="14" height="10" rx="2" />
                <path class="a" d="M74 50h16M74 56h10" />
                <rect class="f" x="38" y="14" width="16" height="12" rx="5" />
                <rect class="f" x="62" y="12" width="16" height="12" rx="5" />
                <rect class="f" x="86" y="14" width="16" height="12" rx="5" />
                <rect class="f" x="38" y="84" width="16" height="12" rx="5" />
                <rect class="f" x="62" y="86" width="16" height="12" rx="5" />
                <rect class="f" x="86" y="84" width="16" height="12" rx="5" />
                <rect class="f" x="8" y="48" width="12" height="14" rx="5" />
                <rect class="f" x="120" y="48" width="12" height="14" rx="5" />
            </svg>
        </div>

        {{-- Kalender agenda --}}
        <div class="dcms-obj" style="--x:90%; --y:14%; --w:110px; --d:11s; --r:8deg; --depth:26;">
            <svg viewBox="0 0 100 100" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <rect class="f" x="12" y="18" width="76" height="70" rx="12" />
                <path d="M12 38h76M32 10v16M68 10v16" />
                <circle cx="30" cy="52" r="2.5" class="dot" /><circle cx="50" cy="52" r="2.5" class="dot" /><circle cx="70" cy="52" r="2.5" class="dot" />
                <circle cx="30" cy="70" r="2.5" class="dot" />
                <rect class="a af" x="42" y="62" width="16" height="16" rx="5" />
                <circle cx="70" cy="70" r="2.5" class="dot" />
            </svg>
        </div>

        {{-- Notulen / clipboard checklist --}}
        <div class="dcms-obj" style="--x:3%; --y:62%; --w:105px; --d:15s; --r:7deg; --depth:22;">
            <svg viewBox="0 0 100 110" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <rect class="f" x="16" y="14" width="68" height="88" rx="10" />
                <rect class="f" x="36" y="6" width="28" height="14" rx="5" />
                <path class="a" d="M28 42l5 5 9-10M28 64l5 5 9-10" />
                <path d="M52 42h20M52 64h20M28 86h44" />
            </svg>
        </div>

        {{-- Papan presentasi dengan grafik --}}
        <div class="dcms-obj" style="--x:91%; --y:52%; --w:140px; --d:14s; --r:-5deg; --depth:16;">
            <svg viewBox="0 0 130 120" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <rect class="f" x="10" y="10" width="110" height="74" rx="10" />
                <path d="M65 84v14M65 98l-22 16M65 98l22 16M58 10V4h14v6" />
                <path class="a" d="M28 66V50M48 66V38M68 66V46M88 66V28" stroke-width="7" />
                <path d="M24 70h80" />
            </svg>
        </div>

        {{-- Dokumen bertanda tangan --}}
        <div class="dcms-obj" style="--x:14%; --y:84%; --w:86px; --d:12s; --r:-10deg; --depth:30;">
            <svg viewBox="0 0 90 110" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path class="f" d="M14 8h44l20 20v70a6 6 0 0 1-6 6H14a6 6 0 0 1-6-6V14a6 6 0 0 1 6-6z" />
                <path d="M58 8v20h20M22 42h40M22 54h40M22 66h26" />
                <path class="a" d="M22 88c6-8 10-8 12 0s6 6 10-2 8-4 12 2" />
            </svg>
        </div>

        {{-- Gelembung diskusi --}}
        <div class="dcms-obj" style="--x:82%; --y:84%; --w:110px; --d:10s; --r:6deg; --depth:24;">
            <svg viewBox="0 0 120 100" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path class="f" d="M10 18a10 10 0 0 1 10-10h50a10 10 0 0 1 10 10v28a10 10 0 0 1-10 10H36l-14 12V56h-2a10 10 0 0 1-10-10z" />
                <circle cx="32" cy="32" r="3" class="dot" /><circle cx="45" cy="32" r="3" class="dot" /><circle cx="58" cy="32" r="3" class="dot" />
                <path class="f af2" d="M54 50h46a10 10 0 0 1 10 10v18a10 10 0 0 1-10 10h-2v10l-12-10H54a10 10 0 0 1-10-10V60" />
                <path class="a" d="M60 68h34M60 76h22" />
            </svg>
        </div>

        {{-- Jam (durasi rapat) --}}
        <div class="dcms-obj dcms-obj-sm" style="--x:24%; --y:8%; --w:64px; --d:9s; --r:0deg; --depth:34;">
            <svg viewBox="0 0 80 80" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <circle class="f" cx="40" cy="40" r="30" />
                <path class="a dcms-clock-hand" d="M40 40V22" />
                <path d="M40 40l12 8" />
            </svg>
        </div>

        {{-- Amplop surat --}}
        <div class="dcms-obj dcms-obj-sm" style="--x:74%; --y:6%; --w:78px; --d:12s; --r:-8deg; --depth:28;">
            <svg viewBox="0 0 100 76" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <rect class="f" x="8" y="8" width="84" height="60" rx="9" />
                <path d="M10 14l40 30 40-30" />
                <circle class="a af" cx="84" cy="12" r="8" />
            </svg>
        </div>

        {{-- Map dokumen --}}
        <div class="dcms-obj dcms-obj-sm" style="--x:93%; --y:33%; --w:70px; --d:16s; --r:10deg; --depth:20;">
            <svg viewBox="0 0 100 84" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path class="f" d="M8 16a6 6 0 0 1 6-6h24l10 10h38a6 6 0 0 1 6 6v46a6 6 0 0 1-6 6H14a6 6 0 0 1-6-6z" />
                <path class="a" d="M8 32h84" />
            </svg>
        </div>

        {{-- Pena --}}
        <div class="dcms-obj dcms-obj-sm" style="--x:6%; --y:42%; --w:56px; --d:11s; --r:-30deg; --depth:32;">
            <svg viewBox="0 0 60 90" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path class="f" d="M22 8h16v58l-8 16-8-16z" />
                <path class="a" d="M22 20h16M22 66h16" />
            </svg>
        </div>

        {{-- Kilau kecil --}}
        <span class="dcms-spark" style="--x:18%; --y:30%; --d:4s;"></span>
        <span class="dcms-spark" style="--x:86%; --y:26%; --d:5.5s;"></span>
        <span class="dcms-spark" style="--x:10%; --y:76%; --d:6s;"></span>
        <span class="dcms-spark" style="--x:95%; --y:72%; --d:4.6s;"></span>
        <span class="dcms-spark" style="--x:66%; --y:93%; --d:5s;"></span>
    </div>
</div>

<style>
    /* ── Lapisan latar: tetap di viewport, di bawah konten ── */
    .dcms-bg {
        position: fixed; inset: 0; z-index: -1;
        overflow: hidden; pointer-events: none;
        --obj-stroke: rgba(71, 105, 160, .42);
        --obj-fill: rgba(255, 255, 255, .62);
        --obj-accent: #3b82f6;
        --obj-accent-2: #8b5cf6;
        --obj-shadow: drop-shadow(0 10px 18px rgba(30, 64, 175, .10));
        --grid-line: rgba(30, 64, 175, .055);
    }
    html.dark .dcms-bg {
        --obj-stroke: rgba(148, 178, 230, .34);
        --obj-fill: rgba(30, 58, 138, .14);
        --obj-accent: #60a5fa;
        --obj-accent-2: #a78bfa;
        --obj-shadow: drop-shadow(0 0 14px rgba(96, 165, 250, .18));
        --grid-line: rgba(148, 178, 230, .05);
    }
    /* Konten di atas latar: lapisan layout tidak boleh menutupinya dengan warna solid */
    html.dark body .fi-layout,
    html.dark body .fi-main { background-color: transparent !important; }

    /* ── Aurora ── */
    .dcms-bg-aurora { position: absolute; inset: -10%; filter: blur(70px); opacity: .55; }
    html.dark .dcms-bg-aurora { opacity: .5; }
    .dcms-blob { position: absolute; border-radius: 50%; will-change: transform; }
    .dcms-blob-1 { width: 42vw; height: 42vw; left: -6vw; top: 4vh;  background: radial-gradient(circle, rgba(139, 92, 246, .45), transparent 65%); animation: dcms-drift-a 26s ease-in-out infinite; }
    .dcms-blob-2 { width: 38vw; height: 38vw; right: -8vw; top: 30vh; background: radial-gradient(circle, rgba(56, 189, 248, .45), transparent 65%); animation: dcms-drift-b 30s ease-in-out infinite; }
    .dcms-blob-3 { width: 34vw; height: 34vw; left: 18vw; bottom: -14vh; background: radial-gradient(circle, rgba(236, 72, 153, .30), transparent 65%); animation: dcms-drift-c 34s ease-in-out infinite; }
    .dcms-blob-4 { width: 30vw; height: 30vw; right: 22vw; top: -12vh; background: radial-gradient(circle, rgba(59, 130, 246, .35), transparent 65%); animation: dcms-drift-a 38s ease-in-out infinite reverse; }
    html.dark .dcms-blob-3 { background: radial-gradient(circle, rgba(219, 39, 119, .32), transparent 65%); }

    /* ── Grid halus dengan pudar di tepi ── */
    .dcms-bg-grid {
        position: absolute; inset: 0;
        background-image:
            linear-gradient(var(--grid-line) 1px, transparent 1px),
            linear-gradient(90deg, var(--grid-line) 1px, transparent 1px);
        background-size: 44px 44px;
        -webkit-mask-image: radial-gradient(ellipse 85% 75% at 50% 40%, #000 35%, transparent 100%);
                mask-image: radial-gradient(ellipse 85% 75% at 50% 40%, #000 35%, transparent 100%);
    }

    /* ── Objek melayang ── */
    .dcms-bg-objects { position: absolute; inset: 0; transform: translate3d(var(--px, 0), var(--py, 0), 0); }
    .dcms-obj {
        position: absolute; left: var(--x); top: var(--y); width: var(--w);
        transform: translate3d(calc(var(--mx, 0px) * var(--depth) / 10), calc(var(--my, 0px) * var(--depth) / 10), 0);
        transition: transform .9s cubic-bezier(.16, 1, .3, 1);
        opacity: 0; animation: dcms-obj-in 1.2s ease-out forwards;
    }
    .dcms-obj:nth-child(2n) { animation-delay: .15s; }
    .dcms-obj:nth-child(3n) { animation-delay: .3s; }
    .dcms-obj svg {
        display: block; width: 100%; height: auto; overflow: visible;
        stroke: var(--obj-stroke); stroke-width: 2.2;
        filter: var(--obj-shadow);
        transform: rotate(var(--r));
        animation: dcms-float var(--d) ease-in-out infinite;
    }
    .dcms-obj .f { fill: var(--obj-fill); }
    .dcms-obj .a { stroke: var(--obj-accent); opacity: .75; }
    .dcms-obj .af { fill: color-mix(in srgb, var(--obj-accent) 18%, transparent); }
    .dcms-obj .af2 { stroke: var(--obj-accent-2); }
    .dcms-obj .dot { fill: var(--obj-stroke); stroke: none; }
    .dcms-clock-hand { transform-origin: 40px 40px; transform-box: view-box; animation: dcms-spin 12s linear infinite; }

    .dcms-spark {
        position: absolute; left: var(--x); top: var(--y); width: 6px; height: 6px; border-radius: 50%;
        background: var(--obj-accent); box-shadow: 0 0 12px 3px color-mix(in srgb, var(--obj-accent) 55%, transparent);
        animation: dcms-twinkle var(--d) ease-in-out infinite;
    }

    @keyframes dcms-float {
        0%, 100% { transform: translateY(0) rotate(var(--r)); }
        50%      { transform: translateY(-18px) rotate(calc(var(--r) + 4deg)); }
    }
    @keyframes dcms-obj-in { from { opacity: 0; } to { opacity: 1; } }
    @keyframes dcms-spin { to { transform: rotate(360deg); } }
    @keyframes dcms-twinkle { 0%, 100% { opacity: .15; transform: scale(.6); } 50% { opacity: .9; transform: scale(1.15); } }
    @keyframes dcms-drift-a { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(6vw, 5vh) scale(1.1); } }
    @keyframes dcms-drift-b { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(-5vw, -6vh) scale(1.08); } }
    @keyframes dcms-drift-c { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(4vw, -5vh) scale(1.12); } }

    /* Layar menengah: objek lebih kecil & samar agar tidak mengganggu konten */
    @media (max-width: 1279.98px) {
        .dcms-obj { width: calc(var(--w) * .75); }
        .dcms-bg-objects { opacity: .7; }
    }
    /* Mobile: cukup aurora + beberapa objek kecil di tepi */
    @media (max-width: 767.98px) {
        .dcms-obj-sm, .dcms-spark:nth-of-type(n+3) { display: none; }
        .dcms-obj { width: calc(var(--w) * .5); }
        .dcms-bg-objects { opacity: .45; }
        .dcms-bg-aurora { filter: blur(50px); }
    }

    @media (prefers-reduced-motion: reduce) {
        .dcms-blob, .dcms-obj svg, .dcms-clock-hand, .dcms-spark { animation: none !important; }
        .dcms-obj { animation: none; opacity: 1; transition: none; transform: none; }
    }
    @media print { .dcms-bg { display: none !important; } }
</style>

<script>
    (function () {
        if (window.__dcmsBgParallax) return;
        window.__dcmsBgParallax = true;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

        let raf = null, mx = 0, my = 0;
        window.addEventListener('mousemove', function (e) {
            mx = (e.clientX / window.innerWidth - .5) * -2;   // -1 … 1, berlawanan arah kursor
            my = (e.clientY / window.innerHeight - .5) * -2;
            if (raf) return;
            raf = requestAnimationFrame(function () {
                raf = null;
                document.querySelectorAll('.dcms-obj').forEach(function (el) {
                    el.style.setProperty('--mx', mx + 'px');
                    el.style.setProperty('--my', my + 'px');
                });
            });
        }, { passive: true });
    })();
</script>
@endpersist
