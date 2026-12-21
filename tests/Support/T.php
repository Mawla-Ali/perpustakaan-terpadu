<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\HttpError;
use PHPUnit\Framework\Assert;

final class T
{
    public static function ok(bool $cond, string $msg = 'kondisi salah'): void
    {
        Assert::assertTrue($cond, $msg);
    }

    public static function eq(mixed $expected, mixed $actual, string $msg = ''): void
    {
        Assert::assertSame($expected, $actual, $msg);
    }

    public static function contains(string $needle, string $haystack, string $msg = ''): void
    {
        Assert::assertStringContainsString($needle, $haystack, $msg);
    }

    public static function containsI(string $needle, string $haystack, string $msg = ''): void
    {
        Assert::assertStringContainsStringIgnoringCase($needle, $haystack, $msg);
    }

    public static function notContains(string $needle, string $haystack, string $msg = ''): void
    {
        Assert::assertStringNotContainsString($needle, $haystack, $msg);
    }

    public static function rejects(int $status, callable $fn, string $msg = ''): void
    {
        try {
            $fn();
        } catch (HttpError $e) {
            Assert::assertSame($status, $e->status, ($msg !== '' ? "$msg: " : '').'status penolakan ('.$e->getMessage().')');

            return;
        }
        Assert::fail(($msg !== '' ? "$msg: " : '')."seharusnya ditolak ($status)");
    }
}
