<?php

use App\Http\Controllers\Controller;
use App\Http\Middleware\AnonymousGate;
use App\Http\Middleware\EnforceSessionLimits;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\HardenRequest;
use App\Http\Middleware\RequireHttps;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\StrictRequestForgery;
use App\Http\Middleware\TrustProxies;
use App\Support\HttpError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\ValidatePathEncoding;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::get('/up', static fn () => response('ok', 200, ['Content-Type' => 'text/plain; charset=utf-8']));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['current', 'next', 'confirm', 'password']);

        $middleware->use([
            SecureHeaders::class,
            ValidatePathEncoding::class,
            InvokeDeferredCallbacks::class,
            TrustProxies::class,
            HardenRequest::class,
            RequireHttps::class,
            PreventRequestsDuringMaintenance::class,
            ValidatePostSize::class,
            TrimStrings::class,
        ]);

        $middleware->web(replace: [PreventRequestForgery::class => StrictRequestForgery::class]);
        $middleware->prependToPriorityList(StartSession::class, AnonymousGate::class);
        $middleware->web(prepend: [AnonymousGate::class]);
        $middleware->alias(['admin' => EnsureAdmin::class, 'limits' => EnforceSessionLimits::class]);

        $middleware->redirectGuestsTo(static fn (Request $r): string => $r->isMethod('GET') && ($next = Controller::safePath($r->getRequestUri(), '')) !== '' && $next !== '/'
            ? '/masuk?lanjut='.rawurlencode($next)
            : '/masuk');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current', 'next', 'confirm', 'password', 'password_confirmation', 'current_password']);
        $exceptions->shouldRenderJsonWhen(static fn () => false);
        $exceptions->dontReport([HttpError::class, TokenMismatchException::class, ThrottleRequestsException::class]);
        $exceptions->context(static function (Throwable $e): array {
            $ref = strtoupper(bin2hex(random_bytes(4)));
            request()->attributes->set('ref', $ref);

            return ['ref' => $ref];
        });

        $exceptions->render(static function (Throwable $e, Request $request) {
            if ($e instanceof ValidationException || $e instanceof AuthenticationException) {
                return null;
            }
            $status = match (true) {
                $e instanceof TokenMismatchException => 419,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };
            $title = [400 => 'Permintaan tidak valid', 403 => 'Tidak diizinkan', 404 => 'Tidak ditemukan', 405 => 'Metode tidak diizinkan', 409 => 'Bentrok', 413 => 'Isi terlalu besar',
                415 => 'Jenis isi tidak didukung', 419 => 'Halaman kedaluwarsa', 422 => 'Tidak dapat diproses', 429 => 'Terlalu banyak permintaan', 503 => 'Sedang sibuk'][$status] ?? 'Terjadi kesalahan';
            $message = match (true) {
                $e instanceof HttpError => $e->getMessage(),
                $status === 419 => 'Halaman ini sudah kedaluwarsa atau berasal dari tempat lain. Muat ulang halamannya lalu coba lagi.',
                $status === 404 => 'Halaman yang Anda cari tidak ada.',
                $status === 403 => 'Anda tidak punya izin untuk membuka ini.',
                $status === 429 => 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
                $status >= 500 => 'Terjadi kesalahan di server. Catat kode rujukan ini bila perlu menghubungi pengelola.',
                default => 'Permintaan tidak dapat diproses.',
            };
            $ref = $status >= 500 ? (string) ($request->attributes->get('ref') ?? strtoupper(bin2hex(random_bytes(4)))) : null;
            if ($status >= 500 && ! $request->attributes->has('ref')) {
                Log::error('['.$ref.'] '.$e::class.': '.$e->getMessage());
            }
            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            return response()->view('pages.error', ['status' => $status, 'title' => $title, 'message' => $message, 'ref' => $ref], $status, $headers);
        });
    })->create();
