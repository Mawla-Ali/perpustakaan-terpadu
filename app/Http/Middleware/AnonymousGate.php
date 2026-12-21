<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AnonymousGate
{
    private const NEW_SESSIONS_PER_MINUTE = 40;

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->knownSession($request)) {
            return $next($request);
        }
        if ($request->path() !== 'masuk') {
            $to = '/masuk';
            if ($request->isMethod('GET')) {
                $next_ = Controller::safePath($request->getRequestUri(), '');
                $to .= $next_ === '' || $next_ === '/' ? '' : '?lanjut='.rawurlencode($next_);
            }

            return new RedirectResponse($to, 303);
        }
        $key = 'anon:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, self::NEW_SESSIONS_PER_MINUTE)) {
            return response('Terlalu banyak permintaan. Coba lagi sebentar lagi.', 429, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        return $next($request);
    }

    private function knownSession(Request $request): bool
    {
        $id = $request->cookies->get((string) config('session.cookie'));

        return is_string($id) && preg_match('/^[A-Za-z0-9]{40}$/', $id) === 1
            && DB::table((string) config('session.table', 'sessions'))->where('id', $id)->exists();
    }
}
