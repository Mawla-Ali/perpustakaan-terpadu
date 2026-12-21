<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Rules;
use Illuminate\Support\HtmlString;

final class Ui
{
    private const ICONS = [
        'dash' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'swap' => '<path d="M4 8h14l-3.5-3.5M20 16H6l3.5 3.5"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',
        'book' => '<path d="M5 4.5h10a3 3 0 013 3V20H8a3 3 0 01-3-3V4.5z"/><path d="M5 17a3 3 0 013-3h10"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.6a3.5 3.5 0 010 6.8M18 14.2a6.3 6.3 0 013.5 5.8"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'alert' => '<path d="M12 4.2l9 15.6H3L12 4.2z"/><path d="M12 10v4.2M12 17.4v.1"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'gear' => '<path d="M9.99 4.98 L10.32 2.45 L13.68 2.45 L14.01 4.98 A7.3 7.3 0 0 1 15.54 5.62 L17.56 4.05 L19.95 6.44 L18.38 8.46 A7.3 7.3 0 0 1 19.02 9.99 L21.55 10.32 L21.55 13.68 L19.02 14.01 A7.3 7.3 0 0 1 18.38 15.54 L19.95 17.56 L17.56 19.95 L15.54 18.38 A7.3 7.3 0 0 1 14.01 19.02 L13.68 21.55 L10.32 21.55 L9.99 19.02 A7.3 7.3 0 0 1 8.46 18.38 L6.44 19.95 L4.05 17.56 L5.62 15.54 A7.3 7.3 0 0 1 4.98 14.01 L2.45 13.68 L2.45 10.32 L4.98 9.99 A7.3 7.3 0 0 1 5.62 8.46 L4.05 6.44 L6.44 4.05 L8.46 5.62 A7.3 7.3 0 0 1 9.99 4.98 Z"/><circle cx="12" cy="12" r="3"/>',
        'calendar' => '<path d="M7 3v3M17 3v3M4 9.5h16"/><path d="M5.5 5h13a1.5 1.5 0 011.5 1.5v12a1.5 1.5 0 01-1.5 1.5h-13A1.5 1.5 0 014 18.5v-12A1.5 1.5 0 015.5 5z"/>',
        'renew' => '<path d="M20 11a8 8 0 10-2.4 5.7"/><path d="M20 4.5V11h-6.5"/>',
        'undo' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h9a6.5 6.5 0 010 13h-3"/>',
        'inn' => '<path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/>',
        'out' => '<path d="M12 15V4m0 0L8 8m4-4l4 4M5 20h14"/>',
        'edit' => '<path d="M4 20h4L19 9a2.1 2.1 0 00-3-3L5 17v3z"/>',
        'dot' => '<circle cx="12" cy="12" r="3"/>',
        'hold' => '<path d="M6 4h12v17l-6-4-6 4V4z"/>',
        'file' => '<path d="M6 3h8l4 4v14H6V3z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
        'user' => '<circle cx="12" cy="8" r="3.8"/><path d="M4.5 20a7.5 7.5 0 0115 0"/>',
        'key' => '<circle cx="8" cy="15" r="3.5"/><path d="M10.5 12.5L20 3M16 7l3 3M13.5 9.5l2 2"/>',
        'logout' => '<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>',
    ];

    public function old(array $values, string $key): string
    {
        $v = session()->hasOldInput() ? old($key, '') : ($values[$key] ?? '');

        return is_scalar($v) ? (string) $v : '';
    }

    public function icon(string $name, int $size = 18): HtmlString
    {
        $paths = self::ICONS[$name] ?? self::ICONS['dot'];

        return new HtmlString('<svg viewBox="0 0 24 24" width="'.$size.'" height="'.$size.'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">'.$paths.'</svg>');
    }

    public function pill(string $kind, string $text, ?string $icon = null): HtmlString
    {
        $kind = in_array($kind, ['good', 'warn', 'crit', 'neutral'], true) ? $kind : 'neutral';

        return new HtmlString('<span class="pill pill-'.$kind.'">'.($icon ? $this->icon($icon, 14)->toHtml() : '').e($text).'</span>');
    }

    public function loanPill(array $l, string $today): HtmlString
    {
        $s = Rules::loanState($l, $today);

        return match ($s['k']) {
            'returned' => $this->pill('neutral', 'Dikembalikan', 'check'),
            'late' => $this->pill('crit', 'Terlambat '.$s['days'].' hari', 'alert'),
            'today' => $this->pill('warn', 'Jatuh tempo hari ini', 'clock'),
            'soon' => $this->pill('warn', $s['days'].' hari lagi', 'clock'),
            default => $this->pill('good', 'Dipinjam', 'dot'),
        };
    }

    public function resPill(array $r, string $today): HtmlString
    {
        $s = Rules::resState($r, $today);

        return match ($s['k']) {
            'ready' => $this->pill('good', 'Siap diambil', 'check'),
            'expired' => $this->pill('crit', 'Lewat batas ambil', 'alert'),
            'wait' => $this->pill('neutral', 'Menunggu antrean', 'hold'),
            'done' => $this->pill('neutral', 'Diambil', 'check'),
            default => $this->pill('neutral', 'Dibatalkan', 'x'),
        };
    }

    public static function standingBadge(array $st): array
    {
        if (! $st['block']) {
            return ['good', 'Boleh meminjam'];
        }

        return [match ($st['block']['k']) {
            'late' => 'crit',
            'fine', 'limit' => 'warn',
            default => 'neutral',
        }, $st['block']['text']];
    }

    public function standingPill(array $st): HtmlString
    {
        [$kind, $text] = self::standingBadge($st);

        return $this->pill($kind, $text, ! $st['block'] ? 'check' : ($st['block']['k'] === 'late' ? 'alert' : 'dot'));
    }

    public static function paginate(array $items, int $page, int $per): array
    {
        $total = count($items);
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, $page), $pages);

        return ['items' => array_slice(array_values($items), ($page - 1) * $per, $per), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }
}
