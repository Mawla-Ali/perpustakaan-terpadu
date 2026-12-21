<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Clock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnforceSessionLimits
{
    public function __construct(private Clock $clock)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if ($user) {
            $session = $request->session();
            $loginAt = (int) $session->get('login_at', 0);
            $expired = $loginAt === 0 || $this->clock->time() - $loginAt > (int) config('library.session_absolute_hours') * 3600;
            if ($expired || ! $user->active) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();

                return redirect('/masuk')->with('flash', ['warn', $expired ? 'Sesi sudah berakhir. Silakan masuk lagi.' : 'Akun ini tidak aktif.']);
            }
            if (! $session->get('pruned')) {
                $session->put('pruned', true);
                $this->prune((int) $user->getAuthIdentifier());
            }
        }

        return $next($request);
    }

    private function prune(int $userId): void
    {
        $ids = array_map(
            static fn (object $r): string => (string) $r->id,
            DB::select('SELECT id FROM sessions WHERE user_id = ? ORDER BY last_activity DESC', [$userId])
        );
        $surplus = array_slice($ids, max(1, (int) config('library.max_sessions')));
        if ($surplus) {
            DB::delete('DELETE FROM sessions WHERE id IN ('.implode(',', array_fill(0, count($surplus), '?')).')', $surplus);
        }
    }
}
