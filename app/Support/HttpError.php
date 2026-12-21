<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class HttpError extends HttpException
{
    public function __construct(public readonly int $status, string $message, array $headers = [])
    {
        parent::__construct($status, $message, null, $headers);
    }

    public static function notFound(string $what = 'Halaman'): self
    {
        return new self(404, "$what tidak ditemukan.");
    }

    public static function forbidden(string $message = 'Anda tidak berhak melakukan ini.'): self
    {
        return new self(403, $message);
    }

    public static function conflict(string $message): self
    {
        return new self(409, $message);
    }
}
