{{-- Login Portal Pengirim Surat: panel cerita alur (kiri) + form (kanan). CSS mandiri, tidak bergantung tema admin. --}}
<div class="pl-screen">
    <style>
        .pl-screen { position: fixed; inset: 0; z-index: 40; display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); background: #f5f7fb; font-family: "Inter", ui-sans-serif, system-ui, sans-serif; overflow-y: auto; color: #0f172a; }
        @media (max-width: 960px) { .pl-screen { grid-template-columns: 1fr; } .pl-side { display: none !important; } }

        /* Panel kiri */
        .pl-side { position: relative; overflow: hidden; color: #fff; padding: 48px 56px; display: flex; flex-direction: column; justify-content: space-between;
            background: radial-gradient(1200px 600px at 110% -10%, rgba(59,130,246,.55), transparent 60%), linear-gradient(150deg, #0b1a40 0%, #13286b 55%, #1d4ed8 100%); }
        .pl-side::after { content: ''; position: absolute; inset: 0; background-image: radial-gradient(rgba(255,255,255,.09) 1px, transparent 1px); background-size: 22px 22px; mask-image: linear-gradient(180deg, #000 0%, transparent 70%); pointer-events: none; }
        .pl-logo-pill { display: inline-flex; align-items: center; gap: 10px; background: rgba(255,255,255,.96); border-radius: 14px; padding: 8px 14px; box-shadow: 0 8px 24px rgba(0,0,0,.18); }
        .pl-logo-pill img { height: 34px; width: auto; }
        .pl-logo-pill span { color: #13286b; font-weight: 800; letter-spacing: .02em; font-size: 14px; }
        .pl-eyebrow { display: inline-block; margin-top: 44px; font-size: 12px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #93c5fd; }
        .pl-h1 { font-size: clamp(28px, 3vw, 40px); line-height: 1.12; font-weight: 800; margin: 10px 0 14px; letter-spacing: -.02em; }
        .pl-lead { font-size: 15.5px; line-height: 1.65; color: #dbeafe; max-width: 460px; margin: 0; }

        .pl-steps { position: relative; z-index: 1; margin-top: 34px; display: grid; gap: 12px; max-width: 470px; }
        .pl-stepc { display: flex; gap: 14px; align-items: flex-start; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14); border-radius: 14px; padding: 14px 16px; backdrop-filter: blur(4px); }
        .pl-stepn { flex-shrink: 0; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-size: 17px; background: rgba(255,255,255,.14); }
        .pl-stept { font-weight: 700; font-size: 14.5px; }
        .pl-stepd { font-size: 13px; color: #bfdbfe; margin-top: 2px; line-height: 1.5; }

        .pl-track { position: relative; z-index: 1; margin-top: 26px; max-width: 470px; background: #fff; color: #0f172a; border-radius: 14px; padding: 14px 16px; box-shadow: 0 18px 40px -18px rgba(0,0,0,.5); }
        .pl-track-h { display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 10px; }
        .pl-track-h b { font-size: 13px; }
        .pl-code { font-family: ui-monospace, monospace; background: #eff6ff; color: #1d4ed8; padding: 2px 7px; border-radius: 6px; font-weight: 700; }
        .pl-bar { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
        .pl-bar i { height: 6px; border-radius: 99px; background: #e2e8f0; }
        .pl-bar i.on { background: linear-gradient(90deg, #2563eb, #10b981); }
        .pl-bar-l { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; margin-top: 6px; font-size: 10.5px; color: #64748b; }
        .pl-bar-l span.on { color: #0f172a; font-weight: 700; }
        .pl-foot { position: relative; z-index: 1; font-size: 12px; color: #93c5fd; margin-top: 30px; }

        /* Panel kanan */
        .pl-main { display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 40px 22px; min-height: 100%; }
        .pl-card { width: 100%; max-width: 420px; }
        .pl-mobile-brand { display: none; text-align: center; margin-bottom: 22px; }
        .pl-mobile-brand img { height: 52px; width: auto; }
        @media (max-width: 960px) { .pl-mobile-brand { display: block; } }
        .pl-badge { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 999px; }
        .pl-title { font-size: 26px; font-weight: 800; letter-spacing: -.02em; margin: 14px 0 6px; color: #0f172a; }
        .pl-desc { font-size: 14px; color: #64748b; margin: 0 0 24px; line-height: 1.6; }
        .pl-form .fi-fo-field-wrp-label span, .pl-form label span { font-weight: 600; }
        .pl-form .fi-input-wrp { border-radius: 10px !important; min-height: 46px; }
        .pl-submit { width: 100%; margin-top: 22px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 48px; border: 0; border-radius: 10px; background: #2563eb; color: #fff; font-weight: 700; font-size: 15px; cursor: pointer; box-shadow: 0 10px 24px -10px rgba(37,99,235,.7); transition: background .15s, transform .05s; }
        .pl-submit:hover { background: #1d4ed8; }
        .pl-submit:active { transform: translateY(1px); }
        .pl-submit:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
        .pl-submit[disabled] { opacity: .75; cursor: progress; }
        .pl-spin { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,.5); border-top-color: #fff; border-radius: 99px; animation: pl-spin .7s linear infinite; }
        @keyframes pl-spin { to { transform: rotate(360deg); } }

        .pl-help { margin-top: 22px; display: flex; gap: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
        .pl-help-i { flex-shrink: 0; width: 32px; height: 32px; border-radius: 9px; display: grid; place-items: center; background: #fef3c7; font-size: 16px; }
        .pl-help b { display: block; font-size: 13.5px; color: #0f172a; }
        .pl-help p { margin: 2px 0 0; font-size: 12.8px; color: #64748b; line-height: 1.55; }

        .pl-how { margin-top: 12px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; }
        .pl-how summary { cursor: pointer; list-style: none; padding: 12px 16px; font-size: 13.5px; font-weight: 600; color: #1d4ed8; display: flex; justify-content: space-between; align-items: center; }
        .pl-how summary::-webkit-details-marker { display: none; }
        .pl-how[open] summary .pl-chev { transform: rotate(180deg); }
        .pl-chev { transition: transform .15s; }
        .pl-how ol { margin: 0; padding: 0 16px 14px 34px; font-size: 13px; color: #475569; line-height: 1.7; }

        .pl-staff { margin-top: 18px; text-align: center; font-size: 12.8px; color: #64748b; }
        .pl-staff a { color: #2563eb; font-weight: 600; text-decoration: none; }
        .pl-staff a:hover { text-decoration: underline; }
        @media (prefers-reduced-motion: reduce) { .pl-spin { animation: none; } }
    </style>

    {{-- ── Kiri: penjelasan singkat alur ── --}}
    <aside class="pl-side" aria-hidden="true">
        <div style="position:relative;z-index:1;">
            <span class="pl-logo-pill">
                <img src="{{ \App\Support\Branding::logoUrl() }}" alt="">
                <span>DCMS</span>
            </span>

            <span class="pl-eyebrow">Portal Pengirim Surat</span>
            <h1 class="pl-h1">Kirim surat, pantau tindak lanjutnya sampai selesai.</h1>
            <p class="pl-lead">Upload surat Anda ke perusahaan induk maupun anak perusahaan, lalu lihat posisi surat dan tanggapannya kapan saja.</p>

            <div class="pl-steps">
                <div class="pl-stepc"><span class="pl-stepn">📤</span><div><div class="pl-stept">Upload surat</div><div class="pl-stepd">Pilih perusahaan tujuan, isi data surat, lampirkan file PDF/JPG.</div></div></div>
                <div class="pl-stepc"><span class="pl-stepn">🗂️</span><div><div class="pl-stept">Diverifikasi &amp; didisposisikan</div><div class="pl-stepd">Sekretariat memeriksa surat dan meneruskannya ke Direktur.</div></div></div>
                <div class="pl-stepc"><span class="pl-stepn">🕒</span><div><div class="pl-stept">Pantau lewat timeline</div><div class="pl-stepd">Setiap langkah tercatat, dan notifikasi dikirim ke email/WhatsApp Anda.</div></div></div>
            </div>

            <div class="pl-track">
                <div class="pl-track-h"><b>Permohonan data akreditasi</b><span class="pl-code">SM-8F3K2Q</span></div>
                <div class="pl-bar"><i class="on"></i><i class="on"></i><i class="on"></i><i></i><i></i></div>
                <div class="pl-bar-l"><span>Diajukan</span><span>Diterima</span><span class="on">Direktur</span><span>PIC</span><span>Selesai</span></div>
            </div>
        </div>
        <div class="pl-foot">© {{ date('Y') }} DCMS · Syifa Global Group</div>
    </aside>

    {{-- ── Kanan: form masuk ── --}}
    <main class="pl-main">
        <div class="pl-card">
            <div class="pl-mobile-brand"><img src="{{ \App\Support\Branding::logoUrl() }}" alt="Logo DCMS"></div>

            <span class="pl-badge">✉️ Portal Pengirim Surat</span>
            <h2 class="pl-title">Masuk ke portal</h2>
            <p class="pl-desc">Gunakan nama pengguna atau email dan kata sandi yang diberikan sekretariat.</p>

            <form wire:submit="authenticate" class="pl-form">
                {{ $this->form }}

                <button type="submit" class="pl-submit" wire:loading.attr="disabled" wire:target="authenticate">
                    <span wire:loading.remove wire:target="authenticate">Masuk</span>
                    <span wire:loading wire:target="authenticate" style="display:inline-flex;align-items:center;gap:8px;"><span class="pl-spin"></span> Memproses…</span>
                </button>
            </form>

            <div class="pl-help">
                <span class="pl-help-i">💡</span>
                <div>
                    <b>Belum punya akun?</b>
                    <p>Hubungi sekretariat perusahaan tujuan. Sekretariat akan membuatkan akun dan mengirim nama pengguna serta kata sandi kepada Anda.</p>
                </div>
            </div>

            <details class="pl-how">
                <summary>Cara mengirim surat lewat portal <span class="pl-chev">▾</span></summary>
                <ol>
                    <li>Masuk dengan akun dari sekretariat.</li>
                    <li>Buka <b>Surat Saya</b>, lalu klik <b>Kirim Surat</b>.</li>
                    <li>Pilih perusahaan tujuan, isi data surat, dan upload file.</li>
                    <li>Simpan <b>kode lacak</b>, lalu pantau statusnya di timeline.</li>
                    <li>Jika surat dikembalikan, perbaiki lalu klik <b>Ajukan Ulang</b>.</li>
                </ol>
            </details>

            <p class="pl-staff">Pegawai internal? <a href="{{ url('/admin/login') }}">Masuk lewat halaman pegawai →</a></p>
        </div>
    </main>
</div>
