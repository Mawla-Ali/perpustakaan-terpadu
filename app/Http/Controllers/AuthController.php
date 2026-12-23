<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Library\Accounts;
use App\Support\Audit;
use App\Support\Clock;
use App\Support\HttpError;
use App\Support\PasswordPolicy;
use App\Support\Prefs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

final class AuthController extends Controller
{
    private const BAD = 'Email atau kata sandi salah.';

    public function __construct(private Accounts $accounts, private Audit $audit, private Clock $clock)
    {
    }

    public function loginForm(Request $r): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return $this->loginPage('', null, self::safePath($this->q($r, 'lanjut'), ''));
    }

    private function loginPage(string $email, ?string $error, string $next, int $status = 200): Response
    {
        return response()->view('pages.login', ['email' => $email, 'error' => $error, 'next' => $next], $status);
    }

    public function login(Request $r): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }
        $email = mb_strtolower(trim($this->field($r, 'email') ?? ''));
        $plain = $this->field($r, 'password') ?? '';
        $next = self::safePath($this->field($r, 'lanjut'), '');
        $show = mb_substr($email, 0, 120);

        $ip = (string) $r->ip();
        $keys = [
            'ie' => ['login:ie:'.hash('sha256', $ip.'|'.$email), 5, 900],
            'ip' => ['login:ip:'.hash('sha256', $ip), 30, 900],
            'em' => ['login:em:'.hash('sha256', $email), 30, 3600],
        ];
        $wait = 0;
        foreach ($keys as [$key, $max, $decay]) {
            if (RateLimiter::hit($key, $decay) > $max) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }
        if ($wait > 0) {
            $this->audit->log('masuk.diblokir', ['sidik' => Audit::fingerprint($email)]);

            return $this->loginPage($show, 'Terlalu banyak percobaan masuk. Coba lagi dalam '.max(1, (int) ceil($wait / 60)).' menit.', $next, 429)->header('Retry-After', (string) $wait);
        }
        if ($email === '' || $plain === '') {
            return $this->loginPage($show, self::BAD, $next, 401);
        }
        $user = $this->accounts->attempt($email, $plain);
        if (! $user) {
            return $this->loginPage($show, self::BAD, $next, 401);
        }
        RateLimiter::clear($keys['ie'][0]);
        Auth::login($user);  
        $r->session()->regenerateToken();
        $r->session()->put('login_at', $this->clock->time());

        return redirect(self::safePath($next, '/'), 303);
    }

    public function logout(Request $r): RedirectResponse
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/masuk', 303);
    }

    public function accountForm(): Response
    {
        return $this->page('account', ['min' => PasswordPolicy::min(), 'perPage' => Prefs::perPage(request()), 'choices' => Prefs::CHOICES]);
    }

    public function changePassword(Request $r): RedirectResponse
    {
        $current = $this->field($r, 'current') ?? '';
        $next = $this->field($r, 'next') ?? '';
        $errors = [];
        if ($current === '') {
            $errors['current'] = 'Isi kata sandi saat ini.';
        }
        if ($next === '' || ($this->field($r, 'confirm') ?? '') !== $next) {
            $errors['next'] = $next === '' ? 'Isi kata sandi baru.' : 'Konfirmasi kata sandi tidak sama.';
        }
        if (! $errors) {
            try {
                $this->accounts->changePassword($r->user(), $r->session()->getId(), $current, $next);

                return $this->go('/akun', 'ok', 'Kata sandi diganti. Perangkat lain sudah dikeluarkan.');
            } catch (HttpError $e) {
                if ($e->status !== 422) {
                    throw $e;
                }
                $errors[$e->getMessage() === 'Kata sandi saat ini salah.' ? 'current' : 'next'] = $e->getMessage();
            }
        }

        $this->invalidMany($r, $errors);
    }
}
