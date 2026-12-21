<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Hashing\Hasher;

final class PepperedHasher implements Hasher
{
    private const DUMMY_ARGON = '$argon2id$v=19$m=65536,t=4,p=1$Y3kwc0JESWhKMTFSWHE2eQ$w5gwji+nAbWAj04sX4LiV9UGSlNm65w7lvyxc7xblVg';

    private const DUMMY_BCRYPT = '$2y$12$Kgpvfk1DXx4znsxbCVSPnentLa7gaCkVOpJgeOFegtZw5PXqR7Tn2';

    private ?string $pepper = null;

    public function __construct(private readonly Hasher $inner, private readonly string $appKey)
    {
    }

    private function pepper(): string
    {
        if ($this->pepper === null) {
            $raw = str_starts_with($this->appKey, 'base64:') ? (string) base64_decode(substr($this->appKey, 7), true) : $this->appKey;
            if ($raw === '') {
                throw new \RuntimeException('APP_KEY belum diisi. Jalankan: php artisan perpustakaan:setup');
            }
            $this->pepper = hash_hkdf('sha256', $raw, 32, 'password-pepper');
        }

        return $this->pepper;
    }

    private function pre(string $plain): string
    {
        return base64_encode(hash_hmac('sha256', $plain, $this->pepper(), true));
    }

    public function dummyHash(): string
    {
        return defined('PASSWORD_ARGON2ID') ? self::DUMMY_ARGON : self::DUMMY_BCRYPT;
    }

    public function info($hashedValue)
    {
        return $this->inner->info($hashedValue);
    }

    public function make(#[\SensitiveParameter] $value, array $options = [])
    {
        return $this->inner->make($this->pre((string) $value), $options);
    }

    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = [])
    {
        if (! is_string($hashedValue) || $hashedValue === '') {
            return false;
        }

        return $this->inner->check($this->pre((string) $value), $hashedValue, $options);
    }

    public function needsRehash($hashedValue, array $options = [])
    {
        return $this->inner->needsRehash($hashedValue, $options);
    }
}
