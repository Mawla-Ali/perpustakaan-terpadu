<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;

class Clock
{
    public function time(): int
    {
        return Carbon::now()->getTimestamp();
    }

    public function now(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@'.$this->time()))->setTimezone(new DateTimeZone('UTC'));
    }
}
