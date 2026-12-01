<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setelah logout SSO, Keycloak mengembalikan browser ke URI callback (post_logout_redirect_uri
 * default, lihat config keycloak-sso) tanpa parameter OAuth. Kunjungan seperti itu bukan
 * callback login, jadi langsung diarahkan ke halaman login DCMS — tidak diteruskan ke
 * handler callback package yang akan gagal karena tidak ada ?code / ?state.
 */
class KeycloakPostLogoutRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')
            && $this->isCallbackPath($request)
            && ! $request->hasAny(['code', 'state', 'error'])) {
            return redirect()->to(Filament::getPanel('admin')->getLoginUrl());
        }

        return $next($request);
    }

    private function isCallbackPath(Request $request): bool
    {
        $callback = config('keycloak-sso.redirect_uri') ?: url('/auth/keycloak/callback');
        $path = trim((string) parse_url($callback, PHP_URL_PATH), '/');

        return $path !== '' && trim($request->path(), '/') === $path;
    }
}
