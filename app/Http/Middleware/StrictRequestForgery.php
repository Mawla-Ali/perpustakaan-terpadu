<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

final class StrictRequestForgery extends PreventRequestForgery
{
    protected $addHttpCookie = false;

    protected function runningUnitTests()
    {
        return false;
    }

    public function handle($request, \Closure $next)
    {
        if ($this->isReading($request) || $this->inExceptArray($request)) {
            return $next($request);
        }
        if (! self::sameOrigin($request) || ! $this->tokensMatch($request)) {
            throw new TokenMismatchException('CSRF token mismatch.');
        }

        return $next($request);
    }

    public static function sameOrigin(Request $r): bool
    {
        $site = $r->headers->get('Sec-Fetch-Site');
        if ($site === 'cross-site' || $site === 'same-site') {
            return false;
        }
        $expected = rtrim((string) config('app.url'), '/');
        $origin = $r->headers->get('Origin');
        if ($origin !== null && $origin !== 'null') {
            return $origin === $expected;
        }
        if ($site === 'same-origin') {
            return true;
        }
        $ref = $r->headers->get('Referer');
        if ($ref !== null) {
            $p = parse_url($ref);

            return is_array($p) && ($p['scheme'] ?? '').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '') === $expected;
        }

        return false;
    }
}
