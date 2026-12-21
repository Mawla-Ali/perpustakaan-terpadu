<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Dates;
use App\Library\Accounts;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\Audit;
use App\Support\Db;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;

final class TestClock
{
    public function advance(int $seconds): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    }
}

final class Services
{
    public Circulation $circulation;

    public Repository $repo;

    public Accounts $accounts;

    public Db $db;

    public Audit $audit;

    public function __construct(Application $app)
    {
        foreach (['circulation' => Circulation::class, 'repo' => Repository::class, 'accounts' => Accounts::class, 'db' => Db::class, 'audit' => Audit::class] as $prop => $class) {
            $this->$prop = $app->make($class);
        }
    }
}

final class World
{
    public const URL = 'http://127.0.0.1:8000';

    public Application $laravel;

    public Services $app;

    public TestClock $clock;

    public string $url;

    public function __construct(array $env = [])
    {
        $this->laravel = Application::getInstance();
        $this->url = $env['APP_URL'] ?? self::URL;
        $https = str_starts_with($this->url, 'https://');
        config([
            'app.url' => $this->url,
            'app.env' => $env['APP_ENV'] ?? 'testing',
            'session.cookie' => $https ? '__Host-sid' : 'sid',
            'session.secure' => $https,
        ]);
        $this->clock = new TestClock();
        $this->app = new Services($this->laravel);
    }

    public function user(string $role = 'petugas', string $name = 'Tester'): array
    {
        static $n = 0;
        $n++;
        $email = "$role$n@contoh.id";
        $password = 'kalimat-rahasia-'.$n.'-xyz';
        $id = $this->app->accounts->create($name, $email, $password, $role);

        return ['id' => $id, 'email' => $email, 'password' => $password];
    }

    public function today(): string
    {
        return Dates::todayIn('Asia/Jakarta', (new \DateTimeImmutable('@'.Carbon::now()->getTimestamp())));
    }

    public function browser(): Browser
    {
        return new Browser($this);
    }

    public function loggedIn(string $role = 'petugas'): Browser
    {
        $u = $this->user($role);
        $b = $this->browser();
        $b->login($u['email'], $u['password']);

        return $b;
    }
}
