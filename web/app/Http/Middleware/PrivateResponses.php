<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrivateResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production')) {
            $url = config('app.url');
            if (config('app.debug') || ! config('session.secure') || ! config('session.encrypt')
                || ! config('session.http_only') || parse_url($url, PHP_URL_SCHEME) !== 'https') {
                return response('Service configuration unavailable', 503, ['Cache-Control' => 'no-store']);
            }
            if (! $request->isSecure() || strcasecmp($request->getHost(), (string) parse_url($url, PHP_URL_HOST)) !== 0) {
                return response('Secure portal origin required', 403, ['Cache-Control' => 'no-store']);
            }
        }

        $response = $next($request);
        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'");
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(self), microphone=()');
        if ($request->is('api/v1/field/*')) {
            $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        if (! $request->is('offline-map')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
