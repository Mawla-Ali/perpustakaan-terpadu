<?php

declare(strict_types=1);

namespace App\Domain;

final class Search
{
    private static function has(string $needle, string ...$haystack): bool
    {
        foreach ($haystack as $h) {
            if (str_contains(mb_strtolower($h), $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function books(Index $ix, string $q = '', string|array $category = '', bool $availableOnly = false): array
    {
        $k = mb_strtolower(trim($q));
        $cats = is_array($category) ? $category : ($category === '' ? [] : [$category]);
        $out = array_filter($ix->books, static fn (array $b): bool => ($k === '' || self::has($k, $b['title'], $b['author'], $b['id']))
            && ($cats === [] || in_array($b['category'], $cats, true))
            && (! $availableOnly || Rules::bookAvail($ix, $b) > 0));
        usort($out, static fn ($a, $z) => strcasecmp($a['title'], $z['title']));

        return $out;
    }

    public static function members(Index $ix, string $q = ''): array
    {
        $k = mb_strtolower(trim($q));
        $out = array_filter($ix->members, static fn (array $m): bool => $k === '' || self::has($k, $m['name'], $m['id']));
        usort($out, static fn ($a, $z) => strcasecmp($a['name'], $z['name']));

        return $out;
    }
}
