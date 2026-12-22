@php
    $sections ??= ['alur', 'eksternal', 'sekre', 'direktur', 'pic', 'faq'];
    $roles = array_values(array_intersect(['eksternal', 'sekre', 'direktur', 'pic'], $sections));
    $roleLabels = ['eksternal' => 'Pengirim Surat', 'sekre' => 'Sekretariat', 'direktur' => 'Direktur', 'pic' => 'PIC'];
    $portal = url('/portal');
@endphp

<style>
    [x-cloak] { display: none !important; }
    .pg-wrap { max-width: 1080px; color: #1f2937; }
    .pg-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 22px 24px; margin-bottom: 20px; }
    .pg-h2 { font-size: 1.1rem; font-weight: 700; color: #111827; margin: 0 0 4px; }
    .pg-sub { font-size: .875rem; color: #6b7280; margin: 0 0 16px; }

    /* Diagram alur */
    .pg-flow { width: 100%; height: auto; display: block; }
    .pg-legend { display: flex; flex-wrap: wrap; gap: 14px; font-size: .78rem; color: #4b5563; margin-top: 10px; }
    .pg-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }

    /* Tab peran */
    .pg-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
    .pg-tab { border: 1px solid #e5e7eb; background: #f9fafb; color: #374151; font-weight: 600; font-size: .875rem; padding: 8px 14px; border-radius: 999px; cursor: pointer; }
    .pg-tab.is-active { background: #059669; border-color: #059669; color: #fff; }

    /* Langkah */
    .pg-step { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 22px; align-items: center; padding: 18px 0; border-top: 1px dashed #e5e7eb; }
    .pg-step:first-of-type { border-top: 0; }
    @media (max-width: 860px) { .pg-step { grid-template-columns: 1fr; } }
    .pg-step-head { display: flex; align-items: center; gap: 10px; margin-bottom: 6px; }
    .pg-num { flex-shrink: 0; width: 28px; height: 28px; border-radius: 999px; background: #059669; color: #fff; font-weight: 700; font-size: .85rem; display: grid; place-items: center; }
    .pg-step-title { font-size: .98rem; font-weight: 700; margin: 0; color: #111827; }
    .pg-step-desc { font-size: .9rem; color: #4b5563; line-height: 1.65; }
    .pg-step-desc b { color: #111827; }
    .pg-kbd { display: inline-block; font-size: .78rem; font-weight: 600; padding: 1px 7px; border-radius: 6px; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }

    /* Layar tiruan */
    .pg-screen { border: 1px solid #d1d5db; border-radius: 12px; overflow: hidden; background: #f3f4f6; box-shadow: 0 10px 28px -12px rgba(0,0,0,.25); font-size: 12px; }
    .pg-bar { display: flex; align-items: center; gap: 5px; padding: 7px 10px; background: #e5e7eb; }
    .pg-dot { width: 9px; height: 9px; border-radius: 999px; }
    .pg-url { margin-left: 8px; flex: 1; background: #fff; border-radius: 6px; padding: 2px 8px; color: #6b7280; font-family: ui-monospace, monospace; font-size: 11px; }
    .pg-nav { display: flex; align-items: center; gap: 12px; padding: 8px 12px; background: #fff; border-bottom: 1px solid #e5e7eb; }
    .pg-brand { font-weight: 800; color: #059669; margin-right: 6px; }
    .pg-navitem { color: #6b7280; }
    .pg-navitem.is-active { color: #059669; font-weight: 700; border-bottom: 2px solid #059669; padding-bottom: 2px; }
    .pg-bell { margin-left: auto; position: relative; }
    .pg-body { padding: 14px; position: relative; min-height: 150px; }
    .pg-row-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
    .pg-title { font-weight: 700; font-size: 14px; color: #111827; }
    .pg-muted { color: #6b7280; font-size: 11px; }
    .pg-btn { display: inline-flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 7px; font-weight: 600; font-size: 11px; color: #fff; background: #059669; white-space: nowrap; }
    .pg-btn.gray { background: #fff; color: #374151; border: 1px solid #d1d5db; }
    .pg-btn.warning { background: #d97706; }
    .pg-btn.info { background: #0284c7; }
    .pg-btn.danger { background: #e11d48; }
    .pg-btns { display: flex; flex-wrap: wrap; gap: 6px; }
    .pg-panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 9px; padding: 10px 12px; }
    .pg-table .pg-tr { display: flex; align-items: center; gap: 10px; padding: 7px 10px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; margin-bottom: 6px; }
    .pg-tr .pg-grow { flex: 1; min-width: 0; }
    .pg-badge { display: inline-block; padding: 1px 7px; border-radius: 999px; font-size: 10px; font-weight: 700; }
    .b-warn { background: #fef3c7; color: #92400e; } .b-info { background: #e0f2fe; color: #075985; }
    .b-prim { background: #ede9fe; color: #5b21b6; } .b-ok { background: #dcfce7; color: #166534; } .b-red { background: #ffe4e6; color: #9f1239; }
    .pg-ptabs { display: flex; gap: 6px; margin-bottom: 10px; flex-wrap: wrap; }
    .pg-ptab { padding: 4px 9px; border-radius: 7px; background: #fff; border: 1px solid #e5e7eb; color: #4b5563; font-size: 11px; }
    .pg-ptab.is-active { border-color: #059669; color: #059669; font-weight: 700; }
    .pg-field { margin-bottom: 8px; }
    .pg-label { font-size: 10.5px; font-weight: 600; color: #374151; margin-bottom: 3px; }
    .pg-input { background: #fff; border: 1px solid #d1d5db; border-radius: 6px; padding: 5px 8px; color: #6b7280; min-height: 24px; }
    .pg-drop { border: 2px dashed #a7f3d0; background: #f0fdf4; border-radius: 8px; padding: 12px; text-align: center; color: #047857; }
    .pg-chip { display: inline-block; background: #ecfdf5; color: #047857; border-radius: 999px; padding: 1px 8px; margin-right: 4px; font-size: 10.5px; font-weight: 600; }
    .pg-toggle { display: inline-block; width: 26px; height: 14px; border-radius: 999px; background: #059669; position: relative; vertical-align: middle; margin-right: 6px; }
    .pg-toggle::after { content: ''; position: absolute; right: 2px; top: 2px; width: 10px; height: 10px; border-radius: 999px; background: #fff; }
    .pg-toggle.off { background: #d1d5db; } .pg-toggle.off::after { right: auto; left: 2px; }
    .pg-modal-bg { position: absolute; inset: 0; background: rgba(17,24,39,.35); display: grid; place-items: center; padding: 12px; }
    .pg-modal { background: #fff; border-radius: 10px; padding: 12px 14px; width: 100%; max-width: 330px; box-shadow: 0 12px 30px rgba(0,0,0,.25); }
    .pg-modal-title { font-weight: 700; font-size: 13px; margin-bottom: 8px; color: #111827; }
    .pg-toast { position: absolute; top: 10px; right: 10px; background: #fff; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a; border-radius: 8px; padding: 8px 10px; max-width: 230px; box-shadow: 0 8px 20px rgba(0,0,0,.12); }
    .pg-alert { background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; }

    /* Penanda "klik di sini" */
    .pg-hl { position: relative; outline: 3px solid #f59e0b; outline-offset: 3px; border-radius: 8px; animation: pg-pulse 1.6s ease-in-out infinite; }
    @keyframes pg-pulse { 0%, 100% { outline-color: #f59e0b; } 50% { outline-color: rgba(245,158,11,.35); } }
    @media (prefers-reduced-motion: reduce) { .pg-hl { animation: none; } }
    .pg-call { position: absolute; z-index: 2; background: #f59e0b; color: #111827; font-weight: 800; font-size: 10.5px; padding: 3px 8px; border-radius: 6px; white-space: nowrap; box-shadow: 0 4px 10px rgba(0,0,0,.15); }
    .pg-call.down::after { content: ''; position: absolute; left: 14px; bottom: -5px; border: 5px solid transparent; border-bottom: 0; border-top-color: #f59e0b; }
    .pg-call.up::after { content: ''; position: absolute; left: 14px; top: -5px; border: 5px solid transparent; border-top: 0; border-bottom-color: #f59e0b; }

    /* Timeline tiruan */
    .pg-tl { position: relative; padding-left: 4px; }
    .pg-tl-item { display: flex; gap: 10px; padding-bottom: 10px; }
    .pg-tl-dot { width: 10px; height: 10px; border-radius: 999px; margin-top: 3px; flex-shrink: 0; }
    .pg-tl-t { font-weight: 700; color: #111827; font-size: 11.5px; }
    .pg-tl-note { margin-top: 3px; background: #f9fafb; border: 1px solid #f3f4f6; border-radius: 6px; padding: 4px 7px; color: #374151; }
    .pg-compare { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    @media (max-width: 760px) { .pg-compare { grid-template-columns: 1fr; } }
    .pg-hidden-row { opacity: .45; text-decoration: line-through; }

    .pg-faq { margin: 0; padding-left: 18px; font-size: .9rem; line-height: 1.75; color: #374151; }

    .dark .pg-card { background: #111827; border-color: #1f2937; }
    .dark .pg-wrap, .dark .pg-step-desc, .dark .pg-faq { color: #d1d5db; }
    .dark .pg-h2, .dark .pg-step-title, .dark .pg-step-desc b { color: #f9fafb; }
    .dark .pg-tab { background: #1f2937; border-color: #374151; color: #e5e7eb; }
    .dark .pg-tab.is-active { background: #059669; color: #fff; }
</style>

<div class="pg-wrap">

{{-- ═══════════ 1. Diagram alur ═══════════ --}}
@if (in_array('alur', $sections, true))
    <div class="pg-card">
        <h2 class="pg-h2">Alur surat masuk</h2>
        <p class="pg-sub">Enam langkah dari surat diupload sampai selesai. Semua langkah tercatat di <b>Timeline</b>, jadi pengirim bisa memantau suratnya.</p>

        <svg class="pg-flow" viewBox="0 0 1040 200" role="img" aria-label="Alur: pengirim upload, sekretariat verifikasi, disposisi ke direktur, direktur tunjuk PIC, PIC tindak lanjut, selesai">
            <defs>
                <marker id="pg-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
                    <path d="M0,0 L10,5 L0,10 z" fill="#9ca3af"/>
                </marker>
            </defs>
            @php
                $nodes = [
                    ['Pengirim', 'upload surat', '📤', '#0284c7', '#e0f2fe'],
                    ['Sekretariat', 'verifikasi', '🗂️', '#d97706', '#fef3c7'],
                    ['Sekretariat', 'disposisi ke Direktur', '📨', '#d97706', '#fef3c7'],
                    ['Direktur', 'tanggapi + tunjuk PIC', '👔', '#7c3aed', '#ede9fe'],
                    ['PIC', 'tindak lanjut', '🛠️', '#059669', '#d1fae5'],
                    ['Selesai', 'hasil ke pengirim', '✅', '#16a34a', '#dcfce7'],
                ];
            @endphp
            @foreach ($nodes as $i => [$who, $what, $icon, $fg, $bg])
                @php $x = 20 + $i * 172; @endphp
                <rect x="{{ $x }}" y="40" width="140" height="96" rx="14" fill="{{ $bg }}" stroke="{{ $fg }}" stroke-width="1.5"/>
                <circle cx="{{ $x + 22 }}" cy="40" r="13" fill="{{ $fg }}"/>
                <text x="{{ $x + 22 }}" y="45" text-anchor="middle" font-size="13" font-weight="700" fill="#fff">{{ $i + 1 }}</text>
                <text x="{{ $x + 70 }}" y="80" text-anchor="middle" font-size="24">{{ $icon }}</text>
                <text x="{{ $x + 70 }}" y="106" text-anchor="middle" font-size="13" font-weight="700" fill="#111827">{{ $who }}</text>
                <text x="{{ $x + 70 }}" y="123" text-anchor="middle" font-size="11" fill="#4b5563">{{ $what }}</text>
                @if ($i < count($nodes) - 1)
                    <line x1="{{ $x + 142 }}" y1="88" x2="{{ $x + 170 }}" y2="88" stroke="#9ca3af" stroke-width="2" marker-end="url(#pg-arrow)"/>
                @endif
            @endforeach
            {{-- Cabang dikembalikan --}}
            <path d="M 262 136 C 262 182, 90 182, 90 140" fill="none" stroke="#e11d48" stroke-width="1.6" stroke-dasharray="5 4" marker-end="url(#pg-arrow)"/>
            <text x="176" y="192" text-anchor="middle" font-size="11" fill="#be123c" font-weight="600">Dikembalikan: pengirim perbaiki lalu ajukan ulang</text>
            {{-- Timeline --}}
            <rect x="20" y="4" width="1000" height="22" rx="11" fill="#f3f4f6"/>
            <text x="520" y="19" text-anchor="middle" font-size="11.5" fill="#374151">🕒 Setiap langkah otomatis masuk Timeline dan mengirim notifikasi ke orang berikutnya</text>
        </svg>

        <div class="pg-legend">
            <span><i style="background:#fef3c7;border:1px solid #d97706"></i>Diajukan / Dikembalikan</span>
            <span><i style="background:#e0f2fe;border:1px solid #0284c7"></i>Diterima (nomor agenda terbit)</span>
            <span><i style="background:#ede9fe;border:1px solid #7c3aed"></i>Disposisi Direktur · PIC ditunjuk · Diproses PIC</span>
            <span><i style="background:#dcfce7;border:1px solid #16a34a"></i>Selesai</span>
            <span><i style="background:#ffe4e6;border:1px solid #e11d48"></i>Ditolak</span>
        </div>
    </div>
@endif

{{-- ═══════════ 2. Langkah per peran ═══════════ --}}
@if ($roles)
<div class="pg-card" x-data="{ tab: '{{ $roles[0] }}' }">
    <h2 class="pg-h2">Langkah demi langkah</h2>
    <p class="pg-sub">Kotak kuning <span class="pg-kbd" style="background:#fef3c7;color:#92400e;border-color:#fcd34d">berkedip</span> menandai tombol yang perlu diklik.</p>

    @if (count($roles) > 1)
        <div class="pg-tabs" role="tablist">
            @foreach ($roles as $r)
                <button type="button" class="pg-tab" :class="{ 'is-active': tab === '{{ $r }}' }" x-on:click="tab = '{{ $r }}'" role="tab">{{ $roleLabels[$r] }}</button>
            @endforeach
        </div>
    @endif

    {{-- ── Pengirim eksternal ── --}}
    @if (in_array('eksternal', $roles, true))
    <div x-show="tab === 'eksternal'">
        <x-panduan.step n="1" title="Minta akun ke sekretariat, lalu masuk portal">
            Hubungi sekretariat untuk dibuatkan akun. Anda akan menerima <b>alamat portal</b> (<code>{{ $portal }}</code>), <b>nama pengguna</b>, dan <b>kata sandi</b>.
            Masukkan keduanya, lalu klik <span class="pg-kbd">Masuk</span>. Satu akun bisa dipakai mengirim ke beberapa perusahaan (induk maupun anak perusahaan).
            <x-slot:mock>
                <x-panduan.screen url="/portal/login">
                    <div style="max-width:220px;margin:6px auto;" class="pg-panel">
                        <div class="pg-title" style="text-align:center;margin-bottom:2px;">Portal Pengirim Surat</div>
                        <div class="pg-muted" style="text-align:center;margin-bottom:10px;">Masuk dengan akun dari sekretariat</div>
                        <div class="pg-field"><div class="pg-label">Nama pengguna / Email</div><div class="pg-input">ext-dinkes</div></div>
                        <div class="pg-field"><div class="pg-label">Kata sandi</div><div class="pg-input">••••••••</div></div>
                        <div style="position:relative;margin-top:14px;">
                            <span class="pg-call down" style="top:-24px;left:0;">Klik</span>
                            <div class="pg-btn pg-hl" style="width:100%;justify-content:center;">Masuk</div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="2" title="Buka “Surat Saya”, klik Kirim Surat">
            Di menu atas pilih <b>Surat Saya</b>, lalu klik <span class="pg-kbd">Kirim Surat</span> di kanan atas.
            <x-slot:mock>
                <x-panduan.screen url="/portal/surat" :nav="['Surat Saya', 'Panduan']" active="Surat Saya">
                    <div class="pg-row-head">
                        <div><div class="pg-title">Surat Saya</div><div class="pg-muted">Surat yang Anda kirim dan statusnya</div></div>
                        <div style="position:relative;">
                            <span class="pg-call down" style="top:-26px;right:0;">Klik di sini</span>
                            <span class="pg-btn pg-hl">⬆ Kirim Surat</span>
                        </div>
                    </div>
                    <div class="pg-table">
                        <div class="pg-tr"><div class="pg-grow"><b>Undangan rapat koordinasi</b><div class="pg-muted">445/9/DINKES/2026</div></div><span class="pg-badge b-ok">Selesai</span></div>
                        <div class="pg-tr"><div class="pg-grow"><b>Permohonan data</b><div class="pg-muted">445/12/DINKES/2026</div></div><span class="pg-badge b-prim">Diproses PIC</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="3" title="Pilih perusahaan tujuan, isi data, upload file">
            Pilih <b>Ditujukan ke</b>: perusahaan induk atau anak perusahaan yang dituju. Surat langsung masuk ke sekretariat perusahaan itu.
            Lalu isi <b>nomor surat</b>, <b>tanggal</b>, <b>perihal</b>, dan <b>sifat</b>. Ringkasan boleh dikosongkan.
            Tarik file ke kotak upload (PDF/JPG/PNG, maks. 10 MB), lalu klik <span class="pg-kbd">Buat</span>.
            <x-slot:mock>
                <x-panduan.screen url="/portal/surat/kirim" :nav="['Surat Saya', 'Panduan']" active="Surat Saya">
                    <div class="pg-title" style="margin-bottom:8px;">Kirim Surat</div>
                    <div class="pg-panel">
                        <div class="pg-field" style="position:relative;margin-top:16px;">
                            <span class="pg-call down" style="top:-24px;left:8px;">Pilih perusahaan tujuan</span>
                            <div class="pg-label">Ditujukan ke *</div>
                            <div class="pg-input pg-hl">RSU Syifa Medika Banjarbaru ▾</div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                            <div class="pg-field"><div class="pg-label">Nomor Surat *</div><div class="pg-input">445/12/DINKES/2026</div></div>
                            <div class="pg-field"><div class="pg-label">Tanggal Surat *</div><div class="pg-input">20 Des 2026</div></div>
                        </div>
                        <div class="pg-field"><div class="pg-label">Perihal *</div><div class="pg-input">Permohonan data akreditasi</div></div>
                        <div style="position:relative;margin-top:14px;">
                            <span class="pg-call down" style="top:-24px;left:8px;">Upload file surat</span>
                            <div class="pg-drop pg-hl">📄 Tarik file ke sini atau <u>pilih file</u></div>
                        </div>
                        <div style="text-align:right;margin-top:10px;"><span class="pg-btn">Buat</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="4" title="Simpan kode lacak">
            Setelah terkirim muncul <b>Kode Lacak</b> (contoh <code>SM-8F3K2Q</code>) dan status <span class="pg-badge b-warn">Diajukan</span>.
            Nomor agenda baru muncul setelah sekretariat menerima surat Anda.
            <x-slot:mock>
                <x-panduan.screen url="/portal/surat/12" :nav="['Surat Saya', 'Panduan']" active="Surat Saya">
                    <div class="pg-toast"><b style="color:#166534">✓ Surat terkirim</b><div class="pg-muted">Kode lacak: SM-8F3K2Q</div></div>
                    <div class="pg-title" style="margin-bottom:8px;">Permohonan data akreditasi</div>
                    <div class="pg-panel" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
                        <div style="position:relative;">
                            <span class="pg-call up" style="top:42px;left:0;">Simpan kode ini</span>
                            <div class="pg-hl" style="padding:2px 4px;"><div class="pg-label">Kode Lacak</div><b style="font-family:monospace">SM-8F3K2Q</b></div>
                        </div>
                        <div><div class="pg-label">Status</div><span class="pg-badge b-warn">Diajukan</span></div>
                        <div><div class="pg-label">Nomor Agenda</div><span class="pg-muted">Terbit setelah diterima</span></div>
                    </div>
                    <div style="height:34px"></div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="5" title="Pantau perkembangan di timeline">
            Buka surat, lalu lihat bagian <b>Riwayat &amp; Tindak Lanjut</b>. Setiap langkah tercatat lengkap dengan waktunya.
            Anda juga menerima notifikasi email/WhatsApp setiap ada perkembangan.
            <x-slot:mock>
                <x-panduan.screen url="/portal/surat/12" :nav="['Surat Saya', 'Panduan']" active="Surat Saya">
                    <div class="pg-panel">
                        <div class="pg-title" style="margin-bottom:8px;">🕒 Riwayat &amp; Tindak Lanjut</div>
                        <div class="pg-tl">
                            <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#0284c7"></span><div><div class="pg-tl-t">Surat diajukan oleh pengirim</div><div class="pg-muted">20 Des 09:12 · Dinas Kesehatan</div></div></div>
                            <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#059669"></span><div><div class="pg-tl-t">Surat diterima sekretariat</div><div class="pg-muted">20 Des 10:03 · Sekretariat</div><div class="pg-tl-note">Nomor agenda 012/SM/SGG/XII/2026</div></div></div>
                            <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#7c3aed"></span><div><div class="pg-tl-t">Didisposisikan ke Direktur</div><div class="pg-muted">20 Des 10:05 · Sekretariat</div></div></div>
                            <div class="pg-tl-item" style="padding-bottom:0"><span class="pg-tl-dot" style="background:#059669"></span><div><div class="pg-tl-t">Progres tindak lanjut</div><div class="pg-muted">21 Des 14:20 · Penanggung jawab</div><div class="pg-tl-note">Data sedang dikumpulkan dari unit terkait.</div></div></div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="6" title="Jika surat dikembalikan, perbaiki lalu ajukan ulang">
            Status <span class="pg-badge b-red">Dikembalikan</span> berarti ada yang perlu diperbaiki. Baca catatan sekretariat,
            klik <span class="pg-kbd">Perbaiki &amp; Ajukan Ulang</span>, ubah data atau ganti file, lalu kirim kembali.
            Jika <span class="pg-badge b-ok">Selesai</span>, hasilnya tampil di <b>Hasil Tindak Lanjut</b>.
            <x-slot:mock>
                <x-panduan.screen url="/portal/surat/12" :nav="['Surat Saya', 'Panduan']" active="Surat Saya">
                    <div class="pg-row-head">
                        <div class="pg-title">Permohonan data akreditasi</div>
                        <div class="pg-btns" style="position:relative;">
                            <span class="pg-btn gray">📎 Lihat File</span>
                            <span class="pg-call down" style="top:-26px;right:0;">Klik untuk memperbaiki</span>
                            <span class="pg-btn warning pg-hl">↻ Perbaiki &amp; Ajukan Ulang</span>
                        </div>
                    </div>
                    <div class="pg-alert"><b>Perlu diperbaiki:</b> Lampiran belum ditandatangani pejabat berwenang.</div>
                    <div class="pg-panel"><div class="pg-label">Status</div><span class="pg-badge b-red">Dikembalikan</span></div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>
    </div>
    @endif

    {{-- ── Sekretariat ── --}}
    @if (in_array('sekre', $roles, true))
    <div x-show="tab === 'sekre'" x-cloak>
        <x-panduan.step n="1" title="Buat akun pengirim">
            Buka menu <b>Dokumen → Pengirim Eksternal</b>, klik <span class="pg-kbd">Buat Akun</span>.
            Isi nama kontak, instansi, email, No. WhatsApp, dan nama pengguna. Kata sandi terisi otomatis.
            Di <b>Boleh mengirim ke</b>, pilih perusahaan yang boleh dituju pengirim. Kosongkan jika boleh ke semua perusahaan.
            <x-slot:mock>
                <x-panduan.screen url="/admin/pengirim-eksternal" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-row-head">
                        <div><div class="pg-title">Pengirim Eksternal</div><div class="pg-muted">Akun pihak luar untuk portal</div></div>
                        <div style="position:relative;">
                            <span class="pg-call down" style="top:-26px;right:0;">Klik di sini</span>
                            <span class="pg-btn pg-hl">＋ Buat Akun</span>
                        </div>
                    </div>
                    <div class="pg-table">
                        <div class="pg-tr"><div class="pg-grow"><b>Budi Santoso</b><div class="pg-muted">Dinas Kesehatan Kota</div></div><span class="pg-muted" style="font-family:monospace">ext-dinkes</span><span class="pg-badge b-ok">Aktif</span></div>
                        <div class="pg-tr"><div class="pg-grow"><b>Rina</b><div class="pg-muted">PT Mitra Medika</div></div><span class="pg-muted" style="font-family:monospace">ext-mitra</span><span class="pg-badge b-ok">Aktif</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="2" title="Kirim data login ke pengirim">
            Setelah disimpan muncul kotak berisi <b>alamat portal, nama pengguna, dan kata sandi</b>.
            Salin dan kirimkan ke pengirim lewat WhatsApp/email. <b>Kata sandi hanya ditampilkan sekali.</b>
            <x-slot:mock>
                <x-panduan.screen url="/admin/pengirim-eksternal" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-toast pg-hl" style="max-width:250px;right:14px;top:22px;">
                        <b style="color:#166534">✓ Akun pengirim dibuat</b>
                        <div class="pg-muted" style="margin-top:3px;line-height:1.5;">Login: {{ $portal }}<br>Pengguna: ext-dinkes<br>Kata sandi: Xk29fPq7mA</div>
                    </div>
                    <span class="pg-call up" style="top:118px;right:14px;">Salin &amp; kirim ke pengirim</span>
                    <div class="pg-title">Pengirim Eksternal</div>
                    <div style="height:120px"></div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="3" title="Cek surat yang masuk dari portal">
            Buka <b>Surat Masuk</b>, tab <b>Perlu Verifikasi</b>. Angka di tab menunjukkan jumlah surat yang menunggu.
            Anda juga mendapat notifikasi setiap ada surat baru.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-title" style="margin-bottom:8px;">Surat Masuk</div>
                    <div class="pg-ptabs" style="position:relative;">
                        <span class="pg-ptab is-active pg-hl">Perlu Verifikasi <span class="pg-badge b-warn">2</span></span>
                        <span class="pg-ptab">Disposisi untuk Saya</span>
                        <span class="pg-ptab">Belum Selesai</span>
                        <span class="pg-ptab">Semua</span>
                    </div>
                    <div class="pg-table">
                        <div class="pg-tr"><div class="pg-grow"><b>Permohonan data akreditasi</b><div class="pg-muted">SM-8F3K2Q · Dinas Kesehatan</div></div><span class="pg-badge b-warn">Diajukan</span></div>
                        <div class="pg-tr"><div class="pg-grow"><b>Penawaran kerja sama</b><div class="pg-muted">SM-Q71ZPD · PT Mitra Medika</div></div><span class="pg-badge b-warn">Diajukan</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="4" title="Periksa file, lalu terima atau kembalikan">
            Klik <span class="pg-kbd">Buka Scan Surat</span> untuk memeriksa file. Jika sesuai, klik <span class="pg-kbd">Terima Surat</span> dan nomor agenda terbit.
            Jika ada yang kurang, klik <span class="pg-kbd">Kembalikan</span> dan tulis apa yang harus diperbaiki.
            Untuk surat yang tidak relevan, pakai <b>Lainnya → Tolak Surat</b>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-title">Permohonan data akreditasi</div>
                    <div class="pg-muted" style="margin-bottom:12px;">SM-8F3K2Q · dari Dinas Kesehatan</div>
                    <div class="pg-btns" style="position:relative;margin-top:22px;">
                        <span class="pg-btn gray">📎 Buka Scan Surat</span>
                        <span class="pg-call down" style="top:-26px;left:118px;">Jika sudah sesuai</span>
                        <span class="pg-btn pg-hl">✓ Terima Surat</span>
                        <span class="pg-btn warning">↩ Kembalikan</span>
                        <span class="pg-btn gray">Lainnya ▾</span>
                    </div>
                    <div class="pg-panel" style="margin-top:12px;display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
                        <div><div class="pg-label">Nomor Agenda</div><span class="pg-muted">Belum terbit</span></div>
                        <div><div class="pg-label">Status</div><span class="pg-badge b-warn">Diajukan</span></div>
                        <div><div class="pg-label">Sumber</div><span class="pg-muted">Portal</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="5" title="Disposisi ke Direktur">
            Klik <span class="pg-kbd">Disposisi ke Direktur</span>. Pilih <b>Perusahaan</b> dulu, lalu pilih <b>Direktur</b>.
            Daftar direktur otomatis menyesuaikan perusahaan yang dipilih. Catatan untuk direktur bersifat internal dan tidak terlihat oleh pengirim.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-title">Permohonan data akreditasi</div>
                    <div style="height:150px"></div>
                    <div class="pg-modal-bg">
                        <div class="pg-modal">
                            <div class="pg-modal-title">Disposisi ke Direktur</div>
                            <div class="pg-field"><div class="pg-label">Perusahaan *</div><div class="pg-input">PT Syifa Global Group ▾</div></div>
                            <div class="pg-field" style="position:relative;">
                                <div class="pg-label">Direktur *</div>
                                <div class="pg-input pg-hl">dr. Andi Pratama ▾</div>
                                <span class="pg-call up" style="top:52px;left:0;">Hanya direktur perusahaan terpilih</span>
                            </div>
                            <div class="pg-field" style="margin-top:28px;"><div class="pg-label">Catatan untuk Direktur (internal)</div><div class="pg-input">Mohon arahan</div></div>
                            <div style="text-align:right;"><span class="pg-btn">Kirim</span></div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>
    </div>
    @endif

    {{-- ── Direktur ── --}}
    @if (in_array('direktur', $roles, true))
    <div x-show="tab === 'direktur'" x-cloak>
        <x-panduan.step n="1" title="Buka disposisi untuk Anda">
            Saat ada disposisi, lonceng notifikasi menyala. Buka <b>Surat Masuk</b>, tab <b>Disposisi untuk Saya</b>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-toast" style="top:6px;"><b>📨 Disposisi surat masuk untuk Anda</b><div class="pg-muted">Sekretariat mendisposisikan “Permohonan data akreditasi”.</div></div>
                    <div class="pg-title" style="margin:44px 0 8px;">Surat Masuk</div>
                    <div class="pg-ptabs">
                        <span class="pg-ptab is-active pg-hl">Disposisi untuk Saya <span class="pg-badge b-red">1</span></span>
                        <span class="pg-ptab">Belum Selesai</span>
                        <span class="pg-ptab">Semua</span>
                    </div>
                    <div class="pg-table"><div class="pg-tr"><div class="pg-grow"><b>Permohonan data akreditasi</b><div class="pg-muted">012/SM/SGG/XII/2026</div></div><span class="pg-badge b-prim">Disposisi Direktur</span></div></div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="2" title="Klik “Tanggapi & Tunjuk PIC”">
            Baca surat (klik <span class="pg-kbd">Buka Scan Surat</span>), lalu klik <span class="pg-kbd">Tanggapi &amp; Tunjuk PIC</span>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-title">Permohonan data akreditasi</div>
                    <div class="pg-muted" style="margin-bottom:12px;">012/SM/SGG/XII/2026 · dari Dinas Kesehatan</div>
                    <div class="pg-btns" style="position:relative;margin-top:22px;">
                        <span class="pg-btn gray">📎 Buka Scan Surat</span>
                        <span class="pg-call down" style="top:-26px;left:118px;">Klik di sini</span>
                        <span class="pg-btn pg-hl">👤＋ Tanggapi &amp; Tunjuk PIC</span>
                        <span class="pg-btn gray">Lainnya ▾</span>
                    </div>
                    <div class="pg-panel" style="margin-top:12px;"><div class="pg-label">Catatan sekretariat</div>Mohon arahan</div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="3" title="Tulis tanggapan, pilih PIC, tentukan tenggat">
            Tulis tanggapan. Aktifkan <b>Tampilkan tanggapan ke pengirim</b> hanya jika pengirim boleh membacanya.
            Pilih satu atau beberapa <b>PIC</b> (hanya pegawai di perusahaan Anda), isi instruksi dan tenggat. PIC <b>langsung mendapat notifikasi</b>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div style="height:210px"></div>
                    <div class="pg-modal-bg">
                        <div class="pg-modal">
                            <div class="pg-modal-title">Tanggapi &amp; Tunjuk PIC</div>
                            <div class="pg-field"><div class="pg-label">Tanggapan Direktur</div><div class="pg-input">Siapkan data sesuai permintaan.</div></div>
                            <div class="pg-field"><span class="pg-toggle off"></span><span class="pg-muted">Tampilkan tanggapan ke pengirim</span></div>
                            <div class="pg-field" style="position:relative;">
                                <div class="pg-label">PIC *</div>
                                <div class="pg-input pg-hl"><span class="pg-chip">Siti — Mutu</span><span class="pg-chip">Rudi — Rekam Medis</span></div>
                                <span class="pg-call up" style="top:56px;left:0;">PIC langsung dapat notifikasi</span>
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:26px;">
                                <div class="pg-field"><div class="pg-label">Instruksi</div><div class="pg-input">Kirim dalam 3 hari</div></div>
                                <div class="pg-field"><div class="pg-label">Tenggat</div><div class="pg-input">24 Des 2026</div></div>
                            </div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="4" title="Pantau progres PIC">
            Progres PIC muncul di <b>Timeline</b>, dan Anda mendapat notifikasi setiap ada progres.
            PIC bisa ditambah lewat <span class="pg-kbd">Tambah PIC</span>. Surat bisa ditutup dengan <span class="pg-kbd">Tandai Selesai</span>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-panel">
                        <div class="pg-title" style="margin-bottom:8px;">🕒 Timeline</div>
                        <div class="pg-tl">
                            <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#7c3aed"></span><div><div class="pg-tl-t">PIC ditunjuk: Siti, Rudi <span class="pg-badge" style="background:#f3f4f6;color:#6b7280">internal</span></div><div class="pg-muted">20 Des 11:00 · dr. Andi Pratama</div></div></div>
                            <div class="pg-tl-item pg-hl" style="padding:4px;"><span class="pg-tl-dot" style="background:#059669"></span><div><div class="pg-tl-t">Progres tindak lanjut</div><div class="pg-muted">21 Des 14:20 · Siti</div><div class="pg-tl-note">Data sedang dikumpulkan dari unit terkait.</div></div></div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>
    </div>
    @endif

    {{-- ── PIC ── --}}
    @if (in_array('pic', $roles, true))
    <div x-show="tab === 'pic'" x-cloak>
        <x-panduan.step n="1" title="Terima notifikasi penunjukan">
            Anda mendapat notifikasi (lonceng, push, email/WhatsApp) saat ditunjuk Direktur.
            Buka <b>Surat Masuk</b>, tab <b>Disposisi untuk Saya</b>, lalu baca instruksi dan tenggat di bagian <b>Disposisi</b>.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-toast" style="top:6px;"><b>👤 Anda ditunjuk sebagai PIC</b><div class="pg-muted">dr. Andi menunjuk Anda (tenggat 24 Des 2026).</div></div>
                    <div class="pg-panel pg-hl" style="margin-top:56px;">
                        <div class="pg-title" style="margin-bottom:6px;">Disposisi</div>
                        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
                            <div><div class="pg-label">Jenis</div><span class="pg-badge b-prim">PIC</span></div>
                            <div><div class="pg-label">Dari</div>dr. Andi Pratama</div>
                            <div><div class="pg-label">Tenggat</div><b>24 Des 2026</b></div>
                        </div>
                        <div class="pg-label" style="margin-top:6px;">Instruksi</div>Kirim data dalam 3 hari
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="2" title="Catat progres">
            Klik <span class="pg-kbd">Catat Progres</span> dan tulis perkembangannya. Matikan <b>Tampilkan ke pengirim</b> jika catatan bersifat internal.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div class="pg-btns" style="position:relative;margin-top:22px;">
                        <span class="pg-btn gray">📎 Buka Scan Surat</span>
                        <span class="pg-call down" style="top:-26px;left:118px;">Klik di sini</span>
                        <span class="pg-btn info pg-hl">✎ Catat Progres</span>
                        <span class="pg-btn">✓ Tandai Selesai</span>
                    </div>
                    <div class="pg-panel" style="margin-top:12px;">
                        <div class="pg-modal-title">Catat Progres</div>
                        <div class="pg-field"><div class="pg-label">Progres *</div><div class="pg-input" style="min-height:40px">Data sedang dikumpulkan dari unit terkait.</div></div>
                        <div><span class="pg-toggle"></span><span class="pg-muted">Tampilkan ke pengirim</span></div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>

        <x-panduan.step n="3" title="Tandai selesai dan isi hasil">
            Setelah tugas selesai, klik <span class="pg-kbd">Tandai Selesai</span> lalu isi <b>Hasil tindak lanjut</b>.
            Untuk surat dari portal, hasil ini wajib diisi dan akan dibaca pengirim.
            <x-slot:mock>
                <x-panduan.screen url="/admin/surat-masuk/12" :nav="['Dokumen', 'Rapat', 'Pengaturan']" active="Dokumen">
                    <div style="height:170px"></div>
                    <div class="pg-modal-bg">
                        <div class="pg-modal">
                            <div class="pg-modal-title">Tandai Selesai</div>
                            <div class="pg-field" style="position:relative;">
                                <div class="pg-label">Hasil tindak lanjut *</div>
                                <div class="pg-input pg-hl" style="min-height:44px;">Data akreditasi telah dikirim ke email Dinas Kesehatan.</div>
                                <span class="pg-call up" style="top:72px;left:0;">Dibaca pengirim</span>
                            </div>
                            <div style="text-align:right;margin-top:28px;"><span class="pg-btn">Konfirmasi</span></div>
                        </div>
                    </div>
                </x-panduan.screen>
            </x-slot:mock>
        </x-panduan.step>
    </div>
    @endif
</div>
@endif

{{-- ═══════════ 3. Yang terlihat oleh pengirim ═══════════ --}}
@if (in_array('faq', $sections, true))
    <div class="pg-card">
        <h2 class="pg-h2">Apa yang terlihat oleh pengirim?</h2>
        <p class="pg-sub">Timeline yang sama ditampilkan dua kali: lengkap untuk pegawai internal, dan disaring untuk pengirim. Catatan internal tidak pernah terlihat oleh pengirim.</p>
        <div class="pg-compare">
            <div>
                <div class="pg-label" style="margin-bottom:6px;">👥 Dilihat pegawai internal</div>
                <x-panduan.screen url="/admin/surat-masuk/12">
                    <div class="pg-tl">
                        <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#7c3aed"></span><div><div class="pg-tl-t">Didisposisikan ke Direktur</div><div class="pg-muted">Rina (Sekretariat)</div></div></div>
                        <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#9ca3af"></span><div><div class="pg-tl-t">Catatan sekretariat <span class="pg-badge" style="background:#f3f4f6;color:#6b7280">internal</span></div><div class="pg-tl-note">Mohon arahan</div></div></div>
                        <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#9ca3af"></span><div><div class="pg-tl-t">PIC ditunjuk: Siti, Rudi <span class="pg-badge" style="background:#f3f4f6;color:#6b7280">internal</span></div></div></div>
                        <div class="pg-tl-item" style="padding-bottom:0"><span class="pg-tl-dot" style="background:#059669"></span><div><div class="pg-tl-t">Progres tindak lanjut</div><div class="pg-muted">Siti</div></div></div>
                    </div>
                </x-panduan.screen>
            </div>
            <div>
                <div class="pg-label" style="margin-bottom:6px;">🌐 Dilihat pengirim di portal</div>
                <x-panduan.screen url="/portal/surat/12">
                    <div class="pg-tl">
                        <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#7c3aed"></span><div><div class="pg-tl-t">Didisposisikan ke Direktur</div><div class="pg-muted">Sekretariat</div></div></div>
                        <div class="pg-tl-item pg-hidden-row"><span class="pg-tl-dot" style="background:#9ca3af"></span><div><div class="pg-tl-t">Catatan sekretariat (disembunyikan)</div></div></div>
                        <div class="pg-tl-item"><span class="pg-tl-dot" style="background:#7c3aed"></span><div><div class="pg-tl-t">Direktur menunjuk penanggung jawab</div><div class="pg-muted">Direktur</div></div></div>
                        <div class="pg-tl-item" style="padding-bottom:0"><span class="pg-tl-dot" style="background:#059669"></span><div><div class="pg-tl-t">Progres tindak lanjut</div><div class="pg-muted">Penanggung jawab</div></div></div>
                    </div>
                </x-panduan.screen>
            </div>
        </div>
    </div>

    <div class="pg-card">
        <h2 class="pg-h2">Pertanyaan umum</h2>
        <ul class="pg-faq">
            <li><b>Kenapa nomor agenda belum ada?</b> Nomor agenda baru terbit setelah sekretariat menerima surat.</li>
            <li><b>Lupa kata sandi?</b> Pengirim menghubungi sekretariat. Sekretariat mengganti kata sandi lewat <b>Pengirim Eksternal → Edit</b>.</li>
            <li><b>Pengirim tidak bisa login di halaman admin?</b> Memang begitu. Akun pengirim hanya bisa login di <code>{{ $portal }}</code>.</li>
            <li><b>Perusahaan yang dituju tidak ada di pilihan "Ditujukan ke"?</b> Hubungi sekretariat untuk menambahkannya di <b>Boleh mengirim ke</b> pada akun Anda.</li>
        </ul>
    </div>
@endif

</div>
