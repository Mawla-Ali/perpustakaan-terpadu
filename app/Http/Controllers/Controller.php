<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\HttpError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    protected function page(string $view, array $data = [], int $status = 200): Response
    {
        return response()->view('pages.'.$view, $data, $status);
    }

    protected function go(string $to, ?string $kind = null, ?string $message = null): RedirectResponse
    {
        $r = redirect($to, 303);

        return $message === null ? $r : $r->with('flash', [$kind ?? 'ok', $message]);
    }

    protected function invalid(Request $r, string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->redirectTo('/'.ltrim($r->path(), '/'));
    }

    protected function invalidMany(Request $r, array $errors): never
    {
        throw ValidationException::withMessages($errors)->redirectTo('/'.ltrim($r->path(), '/'));
    }

    protected function isAdmin(): bool
    {
        return request()->user()?->role === 'admin';
    }

    protected function q(Request $r, string $key): ?string
    {
        $v = $r->query($key);

        return is_string($v) ? $v : null;
    }

    protected function field(Request $r, string $key): ?string
    {
        $v = $r->input($key);

        return is_string($v) ? $v : null;
    }

    public static function safePath(?string $path, string $default): string
    {
        if ($path === null || $path === '' || strlen($path) > 300 || ! preg_match('#^/[A-Za-z0-9/_.\-?=&%+,~]*$#', $path) || str_contains($path, '//') || str_contains($path, '..')) {
            return $default;
        }

        return $path;
    }

    protected function back(Request $r, string $default): string
    {
        return self::safePath($this->field($r, 'kembali'), $default);
    }

    protected function attempt(Request $r, string $fallback, callable $action, string $success): RedirectResponse
    {
        try {
            $result = $action();
        } catch (HttpError $e) {
            if (! in_array($e->status, [404, 409, 422], true)) {
                throw $e;
            }

            return $this->go($this->back($r, $fallback), 'crit', $e->getMessage());
        }

        return $this->go($this->back($r, $fallback), 'ok', is_string($result) && $result !== '' ? $result : $success);
    }
}
