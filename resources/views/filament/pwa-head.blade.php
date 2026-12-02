{{-- PWA: manifest, ikon, warna tema, dan registrasi service worker --}}
{{-- viewport-fit=cover: env(safe-area-inset-*) hanya terisi dengan ini. Meta viewport terakhir
     yang menang, jadi ini menggantikan meta bawaan Filament. Tepi aman dipakai di mobile-bottom-bar. --}}
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="manifest" href="{{ url('/manifest.json') }}">
<meta name="theme-color" content="#0B2545">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="DCMS">
<link rel="apple-touch-icon" href="{{ url('/pwa-icon.svg') }}">
<link rel="apple-touch-icon" sizes="512x512" href="{{ \App\Support\Branding::logoUrl() }}">

<script>
    (function () {
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function (e) {
                    console.warn('[PWA] Service worker gagal didaftarkan:', e);
                });
            });
        }

        // Simpan event beforeinstallprompt agar bisa dipicu oleh tombol "Install Aplikasi".
        window.deferredPwaPrompt = window.deferredPwaPrompt || null;
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            window.deferredPwaPrompt = e;
            window.dispatchEvent(new CustomEvent('pwa-installable'));
        });
        window.addEventListener('appinstalled', function () {
            window.deferredPwaPrompt = null;
            window.dispatchEvent(new CustomEvent('pwa-installed'));
        });
    })();
</script>
