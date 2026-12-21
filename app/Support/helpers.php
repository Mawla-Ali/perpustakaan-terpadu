<?php

declare(strict_types=1);

use App\Domain\Fmt;
use App\Domain\Rules;

function rp(int|float $n): string
{
    return Rules::rp($n);
}

function d_short(string $d): string
{
    return Fmt::short($d);
}

function d_day(string $d): string
{
    return Fmt::day($d);
}

function d_long(string $d): string
{
    return Fmt::long($d);
}

function d_full(string $d): string
{
    return Fmt::full($d);
}

function href(string $path, array $query = []): string
{
    $query = array_filter($query, static fn ($v) => $v !== null && $v !== '' && $v !== false);

    return $path.($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function asset_v(string $name): string
{
    $file = public_path('assets/'.$name);

    return '/assets/'.$name.(is_file($file) ? '?v='.filemtime($file) : '');
}
