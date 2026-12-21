<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TrustProxies
{
    public function handle(Request $request, Closure $next): Response
    {
        $ips = array_map(
            static fn (string $ip): string => $ip === 'REMOTE_ADDR' ? (string) $request->server->get('REMOTE_ADDR') : $ip,
            (array) config('library.trusted_proxies')
        );
        $request::setTrustedProxies($ips, Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        return $next($request);
    }
}
