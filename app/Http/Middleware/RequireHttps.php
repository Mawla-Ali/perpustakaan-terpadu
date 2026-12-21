<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\HttpError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = (string) config('app.url');
        if (str_starts_with($base, 'https://') && ! $request->isSecure()) {
            if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
                return redirect()->to(rtrim($base, '/').$request->getRequestUri(), 308);
            }
            throw new HttpError(400, 'Gunakan HTTPS.');
        }

        return $next($request);
    }
}
