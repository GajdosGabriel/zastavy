<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prihlasovací token žije v httpOnly cookie (JavaScript ho nevidí, takže ho XSS nevykradne).
 * Sanctum však očakáva Bearer hlavičku, tak ju z cookie doplníme, ak ju klient neposlal sám.
 */
class AuthTokenFromCookie
{
    public const COOKIE = 'auth_token';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->bearerToken() && is_string($token = $request->cookie(self::COOKIE)) && $token !== '') {
            if ($request->isMethodSafe() || $this->isSameOrigin($request)) {
                $request->headers->set('Authorization', 'Bearer '.$token);
            }
        }

        return $next($request);
    }

    /**
     * CSRF ochrana pre cookie autentifikáciu na mutujúcich requestoch:
     * ak prehliadač pošle Origin (alebo Referer), jeho host musí patriť nám.
     */
    private function isSameOrigin(Request $request): bool
    {
        $source = $request->headers->get('Origin') ?: $request->headers->get('Referer');
        if (! $source) {
            return true;
        }

        $sourceHost = parse_url($source, PHP_URL_HOST);
        if (! $sourceHost) {
            return false;
        }

        $allowed = array_filter([
            $request->getHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST),
            parse_url((string) env('FRONTEND_URL'), PHP_URL_HOST),
        ]);

        return in_array(mb_strtolower($sourceHost), array_map('mb_strtolower', $allowed), true);
    }
}
