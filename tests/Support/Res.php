<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\HttpFoundation\Response;

final class Res
{
    public int $status;

    public array $headers = [];

    public string $body;

    public array $cookies = [];

    public function __construct(Response $r)
    {
        $this->status = $r->getStatusCode();
        foreach ($r->headers->allPreserveCase() as $name => $values) {
            if (strcasecmp($name, 'Set-Cookie') !== 0) {
                $this->headers[$this->canon($name)] = (string) end($values);
            }
        }
        foreach ($r->headers->getCookies() as $c) {
            $this->cookies[] = (string) $c;
        }
        $this->body = (string) $r->getContent();
    }

    public function location(): ?string
    {
        $to = $this->headers['Location'] ?? null;
        if ($to === null) {
            return null;
        }

        return ((string) parse_url($to, PHP_URL_PATH) ?: '/').(($q = parse_url($to, PHP_URL_QUERY)) ? '?'.$q : '');
    }

    public function toLogin(): bool
    {
        return in_array($this->status, [302, 303], true) && str_starts_with((string) $this->location(), '/masuk');
    }

    private function canon(string $name): string
    {
        return implode('-', array_map('ucfirst', explode('-', strtolower($name))));
    }
}
