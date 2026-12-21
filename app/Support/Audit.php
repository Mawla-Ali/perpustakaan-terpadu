<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Auth;

final class Audit
{
    public function __construct(private Db $db, private Clock $clock)
    {
    }

    public function log(string $action, array $detail = [], ?int $userId = null): void
    {
        $this->db->insert('audit_log', [
            'logged_at' => $this->clock->now()->format('Y-m-d\TH:i:s\Z'),
            'user_id' => $userId ?? Auth::id(),
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? '' : (string) request()->ip(),
            'action' => mb_substr($action, 0, 80),
            'detail' => $detail ? mb_substr(json_encode($detail, JSON_UNESCAPED_UNICODE) ?: '', 0, 500) : null,
        ]);
    }

    public static function fingerprint(string $value): string
    {
        return substr(hash('sha256', mb_strtolower($value)), 0, 12);
    }
}
