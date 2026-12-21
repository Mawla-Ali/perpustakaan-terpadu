<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\HttpError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role !== 'admin') {
            throw HttpError::forbidden('Hanya admin yang boleh membuka halaman ini.');
        }

        return $next($request);
    }
}
