<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\HttpError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class HardenRequest
{
    private const MAX_BODY = 65536;

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getRealMethod(), ['GET', 'HEAD', 'POST'], true)) {
            throw new HttpError(405, 'Metode tidak diizinkan.', ['Allow' => 'GET, HEAD, POST']);
        }

        $expected = parse_url((string) config('app.url'));
        $host = strtolower((string) ($expected['host'] ?? '')).(isset($expected['port']) ? ':'.$expected['port'] : '');
        if (strtolower($request->getHttpHost()) !== $host) {
            throw new HttpError(400, 'Alamat situs tidak dikenal.');
        }

        $uri = $request->server->get('REQUEST_URI', '/');
        $path = rawurldecode((string) parse_url('http://x'.(is_string($uri) ? $uri : '/'), PHP_URL_PATH));
        if (! is_string($uri) || ! str_starts_with($uri, '/') || str_starts_with($uri, '//') || preg_match('/[\x00-\x20\x7f\\\\]/', $uri) || strlen($uri) > 2048
            || preg_match('#(^|/)\.\.?(/|$)#', $path) || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            throw new HttpError(400, 'Alamat tidak valid.');
        }

        if ($request->isMethod('POST')) {
            $type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));
            if ($type !== 'application/x-www-form-urlencoded') {
                throw new HttpError(415, 'Jenis isi tidak didukung.');
            }
            if ((int) $request->headers->get('Content-Length') > self::MAX_BODY || strlen($request->getContent()) > self::MAX_BODY) {
                throw new HttpError(413, 'Isi terlalu besar.');
            }
        }

        $this->inspect($request->query->all(), 0);
        $this->inspect($request->request->all(), 0);

        return $next($request);
    }

    private function inspect(array $data, int $depth): void
    {
        if ($depth > 3) {
            throw new HttpError(400, 'Isian terlalu bersarang.');
        }
        foreach ($data as $k => $v) {
            foreach ([(string) $k, is_string($v) ? $v : ''] as $s) {
                if ($s !== '' && (str_contains($s, "\0") || ! mb_check_encoding($s, 'UTF-8'))) {
                    throw new HttpError(400, 'Isian memuat karakter yang tidak sah.');
                }
            }
            if (is_array($v)) {
                $this->inspect($v, $depth + 1);
            }
        }
    }
}
