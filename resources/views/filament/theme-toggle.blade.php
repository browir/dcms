{{-- Tombol ganti mode terang/gelap di topbar. Memakai mekanisme tema bawaan Filament
     (event theme-changed → localStorage 'theme' → kelas .dark di <html>).
     Ikon bulan & matahari ditumpuk; transisinya digerakkan oleh html.dark sehingga selalu
     sinkron dengan tema aktif. Klik memicu gelombang (ripple) + putaran singkat. --}}
<div class="fi-topbar-item dcms-theme-toggle" x-data="{ burst: false }">
    <button
        type="button"
        x-on:click="
            burst = false;
            $nextTick(() => { burst = true; setTimeout(() => burst = false, 650); });
            $dispatch('theme-changed', $store.theme === 'dark' ? 'light' : 'dark');
        "
        x-bind:class="{ 'is-burst': burst }"
        x-bind:title="$store.theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
        x-bind:aria-label="$store.theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
        x-bind:aria-pressed="$store.theme === 'dark' ? 'true' : 'false'"
        class="dcms-theme-toggle-btn"
    >
        <span class="dcms-tt-ripple" aria-hidden="true"></span>

        {{-- Bulan: tampil di mode terang --}}
        <svg class="dcms-tt-icon dcms-tt-moon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
        </svg>

        {{-- Matahari: tampil di mode gelap (sinar & inti dipisah agar sinar bisa berputar) --}}
        <svg class="dcms-tt-icon dcms-tt-sun" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
            <g class="dcms-tt-rays">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636" />
            </g>
            <circle cx="12" cy="12" r="3.75" />
        </svg>
    </button>

    <style>
        .dcms-theme-toggle { display: flex; align-items: center; margin-right: .25rem; }

        .dcms-theme-toggle-btn {
            position: relative; overflow: hidden;
            display: flex; align-items: center; justify-content: center;
            width: 2.25rem; height: 2.25rem; border-radius: 50%;
            color: rgba(255, 255, 255, .8);
            background-color: transparent;
            -webkit-tap-highlight-color: transparent;
            transition: background-color .25s ease, color .25s ease, box-shadow .3s ease,
                        transform .25s cubic-bezier(.34, 1.56, .64, 1);
        }
        .dcms-theme-toggle-btn:hover {
            background-color: rgba(255, 255, 255, .12);
            color: #fff;
            transform: scale(1.08);
            box-shadow: 0 0 0 1px rgba(255, 255, 255, .12), 0 0 14px rgba(147, 197, 253, .35);
        }
        .dcms-theme-toggle-btn:active { transform: scale(.9); }
        .dcms-theme-toggle-btn:focus-visible { outline: 2px solid #93c5fd; outline-offset: 2px; }

        html.dark .dcms-theme-toggle-btn { color: #fcd34d; }
        html.dark .dcms-theme-toggle-btn:hover {
            background-color: rgba(252, 211, 77, .12);
            color: #fde68a;
            box-shadow: 0 0 0 1px rgba(252, 211, 77, .25), 0 0 16px rgba(252, 211, 77, .45);
        }

        /* ── Ikon ditumpuk, transisi putar + skala ── */
        .dcms-tt-icon {
            position: absolute; inset: 0; margin: auto;
            width: 1.2rem; height: 1.2rem;
            transition: transform .5s cubic-bezier(.34, 1.56, .64, 1), opacity .3s ease;
        }
        .dcms-tt-moon { transform: rotate(0) scale(1); opacity: 1; }
        .dcms-tt-sun  { transform: rotate(-90deg) scale(.3); opacity: 0; }
        html.dark .dcms-tt-moon { transform: rotate(90deg) scale(.3); opacity: 0; }
        html.dark .dcms-tt-sun  { transform: rotate(0) scale(1); opacity: 1; }

        /* Hover: bulan bergoyang, sinar matahari berputar pelan */
        .dcms-tt-rays { transform-origin: 12px 12px; transform-box: view-box; }
        .dcms-theme-toggle-btn:hover .dcms-tt-moon { animation: dcms-tt-wobble .7s ease-in-out; }
        html.dark .dcms-theme-toggle-btn:hover .dcms-tt-moon { animation: none; }
        html.dark .dcms-theme-toggle-btn:hover .dcms-tt-rays { animation: dcms-tt-spin 3s linear infinite; }

        /* Klik: gelombang menyebar + ikon berputar singkat */
        .dcms-tt-ripple {
            position: absolute; inset: 0; margin: auto;
            width: 100%; height: 100%; border-radius: 50%;
            background: radial-gradient(circle, rgba(147, 197, 253, .55) 0%, rgba(147, 197, 253, 0) 70%);
            transform: scale(0); opacity: 0; pointer-events: none;
        }
        html.dark .dcms-tt-ripple {
            background: radial-gradient(circle, rgba(252, 211, 77, .6) 0%, rgba(252, 211, 77, 0) 70%);
        }
        .dcms-theme-toggle-btn.is-burst .dcms-tt-ripple { animation: dcms-tt-ripple .65s ease-out; }
        .dcms-theme-toggle-btn.is-burst { animation: dcms-tt-pop .45s cubic-bezier(.34, 1.56, .64, 1); }

        @keyframes dcms-tt-wobble {
            0%, 100% { transform: rotate(0); }
            25% { transform: rotate(-14deg); }
            60% { transform: rotate(10deg); }
        }
        @keyframes dcms-tt-spin { to { transform: rotate(360deg); } }
        @keyframes dcms-tt-ripple {
            0%   { transform: scale(0);   opacity: 1; }
            100% { transform: scale(1.6); opacity: 0; }
        }
        @keyframes dcms-tt-pop {
            0% { transform: scale(.85); }
            60% { transform: scale(1.12); }
            100% { transform: scale(1); }
        }

        @media (prefers-reduced-motion: reduce) {
            .dcms-theme-toggle-btn, .dcms-tt-icon { transition: opacity .2s ease, background-color .2s ease; }
            .dcms-theme-toggle-btn:hover, .dcms-theme-toggle-btn:active { transform: none; }
            .dcms-tt-moon, .dcms-tt-sun, html.dark .dcms-tt-moon, html.dark .dcms-tt-sun { transform: none; }
            .dcms-theme-toggle-btn:hover .dcms-tt-moon,
            html.dark .dcms-theme-toggle-btn:hover .dcms-tt-rays,
            .dcms-theme-toggle-btn.is-burst,
            .dcms-theme-toggle-btn.is-burst .dcms-tt-ripple { animation: none; }
        }
    </style>
</div>
