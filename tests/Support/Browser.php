<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;

final class Browser
{
    public array $cookies = [];

    public array $expires = [];

    public string $html = '';

    public ?Res $last = null;

    public string $ip = '203.0.113.7';

    public function __construct(public World $world)
    {
    }

    public function request(string $method, string $path, array $query = [], array $post = [], array $headers = [], array $server = [], bool $plain = false): Res
    {
        foreach ($this->expires as $name => $at) {
            if ($at !== 0 && $at <= Carbon::now()->getTimestamp()) {
                unset($this->cookies[$name], $this->expires[$name]);
            }
        }
        $p = parse_url($this->world->url);
        $authority = $p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        $uri = ($plain ? 'http' : $p['scheme']).'://'.$authority.$path.($query ? '?'.http_build_query($query) : '');
        $env = ['REMOTE_ADDR' => $this->ip];
        foreach ($headers as $k => $v) {
            if (strtolower($k) !== 'host') {
                $env['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
            }
        }
        if ($method === 'POST') {
            $env['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
            $env['CONTENT_LENGTH'] = (string) strlen(http_build_query($post));
        }
        $request = Request::create($uri, $method, $method === 'POST' ? $post : [], $this->cookies, [], $server + $env);
        if (isset($headers['host'])) {
            $request->headers->set('Host', $headers['host']);
            $request->server->set('HTTP_HOST', $headers['host']);
        }

        return $this->send($request);
    }

    public function send(Request $request): Res
    {
        $app = $this->world->laravel;
        $app->forgetScopedInstances();
        $app->forgetInstance('session.store');
        $app['session']->forgetDrivers();
        $app['auth']->forgetGuards();
        $app->forgetInstance('auth.driver');
        $app->forgetInstance('redirect');
        $kernel = $app->make(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        foreach ($response->headers->getCookies() as $c) {
            if ($c->getValue() === '' || ($c->getExpiresTime() !== 0 && $c->getExpiresTime() <= Carbon::now()->getTimestamp())) {
                unset($this->cookies[$c->getName()], $this->expires[$c->getName()]);
            } else {
                $this->cookies[$c->getName()] = $c->getValue();
                $this->expires[$c->getName()] = $c->getExpiresTime();
            }
        }
        $res = new Res($response);
        $this->last = $res;
        if (str_contains($res->body, 'name="_token"')) {
            $this->html = $res->body;
        }

        return $res;
    }

    public function get(string $path, array $query = [], array $headers = []): Res
    {
        return $this->request('GET', $path, $query, [], $headers + ['sec-fetch-site' => 'same-origin']);
    }

    public function post(string $path, array $post = [], array $headers = [], bool $withToken = true): Res
    {
        if ($withToken && ! isset($post['_token'])) {
            $post['_token'] = $this->token();
        }

        return $this->request('POST', $path, [], $post, $headers + ['origin' => $this->world->url, 'sec-fetch-site' => 'same-origin']);
    }

    public function token(): string
    {
        return preg_match('/name="_token" value="([^"]+)"/', $this->html, $m) ? html_entity_decode($m[1]) : '';
    }

    public function login(string $email, string $password): Res
    {
        $this->get('/masuk');

        return $this->post('/masuk', ['email' => $email, 'password' => $password]);
    }

    public function follow(Res $res): Res
    {
        T::ok(in_array($res->status, [301, 302, 303, 307, 308], true), 'bukan pengalihan: '.$res->status);
        $to = (string) $res->headers['Location'];
        $path = parse_url($to, PHP_URL_PATH).(($q = parse_url($to, PHP_URL_QUERY)) ? '?'.$q : '');

        return $this->get($path);
    }

    public function body(): string
    {
        return $this->last?->body ?? '';
    }

    public function sessionId(): ?string
    {
        $raw = $this->cookies[(string) config('session.cookie')] ?? null;
        if ($raw === null) {
            return null;
        }
        $plain = $this->world->laravel['encrypter']->decrypt($raw, false);

        return preg_match('/^(?:[a-f0-9]{40,}\|)?([A-Za-z0-9]{40})$/', (string) $plain, $m) ? $m[1] : (string) $plain;
    }
}
