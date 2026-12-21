<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Lists;
use App\Library\Accounts;
use App\Library\Circulation;
use App\Library\Repository;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\Db as LibraryDb;
use App\Support\PepperedHasher;
use App\Support\Preflight;
use App\Support\Ui;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([LibraryDb::class, Clock::class, Audit::class, Repository::class, Circulation::class, Accounts::class] as $class) {
            $this->app->scoped($class);
        }
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            Preflight::assertSafe((string) config('app.env'), (string) config('app.url'), (string) config('app.key'), (bool) config('app.debug'));
        }

        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Route::pattern('id', '[A-Za-z0-9._-]{1,60}');

        Hash::extend('peppered', fn (Application $app) => new PepperedHasher(
            Hash::driver(defined('PASSWORD_ARGON2ID') ? 'argon2id' : 'bcrypt'),
            (string) config('app.key'),
        ));

        RateLimiter::for('write', fn (Request $r): Limit => Limit::perMinute(120)->by('write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('search', fn (Request $r): Limit => Limit::perMinute(300)->by('search:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('password', fn (Request $r): Limit => Limit::perMinutes(15, 10)->by('password:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));

        View::composer('layouts.app', function ($view): void {
            $repo = app(Repository::class);
            $view->with(['settings' => $repo->settings(), 'today' => $repo->today(), 'lateCount' => $repo->lateCount()]);
        });
        View::composer('pages.*', function ($view): void {
            $view->with(['here' => \App\Http\Controllers\Controller::safePath(request()->getRequestUri(), '/pemantauan'), 'today' => app(Repository::class)->today()]);
        });
        View::composer('layouts.bare', function ($view): void {
            try {
                $name = (string) (app(Repository::class)->settings()['name'] ?? '');
            } catch (\Throwable) {
                $name = '';
            }
            $view->with('libraryName', trim($name));
        });
        View::share('v', new Ui());
    }
}
