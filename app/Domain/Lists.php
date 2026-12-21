<?php

declare(strict_types=1);

namespace App\Domain;
final class Lists
{
    public const CATEGORIES = [
        '000' => 'Karya umum & komputer', '100' => 'Filsafat & psikologi', '200' => 'Agama', '300' => 'Ilmu sosial', '400' => 'Bahasa',
        '500' => 'Sains & matematika', '600' => 'Teknologi', '700' => 'Seni & olahraga', '800' => 'Sastra', '900' => 'Sejarah & geografi',
    ];

    public const MEMBER_TYPES = ['Anak', 'Dewasa', 'Lansia'];

    public static function categoryName(string $code): string
    {
        return self::CATEGORIES[$code] ?? 'Lainnya';
    }
}
